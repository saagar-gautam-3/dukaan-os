<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\StockTakeStatus;
use App\Exceptions\StockTakeCompletionException;
use App\Models\Product;
use App\Models\Shop;
use App\Models\StockBalance;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\AuditTrail;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CompleteStockTake
{
    public function __construct(
        protected AdjustStock $adjustStock,
    ) {}

    /** @return array{adjusted_count: int, skipped_count: int, gain_value: string, loss_value: string} */
    public function handle(StockTake $take, User|int|null $user = null): array
    {
        return $this->execute($take, $user);
    }

    /** @return array{adjusted_count: int, skipped_count: int, gain_value: string, loss_value: string} */
    public function execute(StockTake $take, User|int|null $user = null): array
    {
        if ($user instanceof User) {
            $actor = $user;
        } elseif (is_int($user)) {
            $actor = User::findOrFail($user);
        } else {
            $actor = auth()->user();
        }

        if (! $actor instanceof User) {
            throw new InvalidArgumentException(__('errors.tenant_context_missing'));
        }

        if (TenantContext::has() && (int) TenantContext::getShopId() !== (int) $take->shop_id) {
            throw new InvalidArgumentException(__('errors.tenant_context_missing'));
        }

        $shop = Shop::findOrFail($take->shop_id);

        return TenantContext::runAs($shop, function () use ($take, $actor, $shop): array {
            return DB::transaction(function () use ($take, $actor, $shop): array {
                /** @var StockTake $lockedTake */
                $lockedTake = StockTake::where('id', $take->id)->lockForUpdate()->firstOrFail();

                if ($lockedTake->status === StockTakeStatus::Completed) {
                    throw StockTakeCompletionException::alreadyCompleted();
                }

                if ($lockedTake->status === StockTakeStatus::Cancelled) {
                    throw StockTakeCompletionException::cancelled();
                }

                if ($lockedTake->status !== StockTakeStatus::Counting) {
                    $hasCounts = StockTakeItem::where('stock_take_id', $lockedTake->id)
                        ->whereNotNull('counted_qty')
                        ->exists();

                    throw $hasCounts
                        ? StockTakeCompletionException::notCounting()
                        : StockTakeCompletionException::noCounts();
                }

                /** @var Collection<int, StockTakeItem> $items */
                $items = StockTakeItem::where('stock_take_id', $lockedTake->id)
                    ->whereNotNull('counted_qty')
                    ->orderBy('product_id')
                    ->lockForUpdate()
                    ->get();

                if ($items->isEmpty()) {
                    throw StockTakeCompletionException::noCounts();
                }

                $productIds = $items->pluck('product_id')->all();

                $products = Product::where('shop_id', $shop->id)
                    ->whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $warehouse = Warehouse::where('shop_id', $shop->id)
                    ->where('is_default', true)
                    ->first()
                    ?? Warehouse::where('shop_id', $shop->id)->first();

                if (! $warehouse instanceof Warehouse) {
                    throw StockTakeCompletionException::noWarehouse();
                }

                $balances = StockBalance::where('warehouse_id', $warehouse->id)
                    ->whereIn('product_id', $productIds)
                    ->orderBy('product_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('product_id');

                $offenders = [];
                foreach ($items as $item) {
                    $delta = Money::subtract((string) $item->counted_qty, (string) $item->system_qty, 3);
                    if (Money::compare($delta, '0', 3) >= 0) {
                        continue;
                    }

                    $current = $balances->has($item->product_id)
                        ? (string) $balances->get($item->product_id)->quantity
                        : '0.000';

                    if (Money::compare(Money::add($current, $delta, 3), '0', 3) < 0) {
                        $product = $products->get($item->product_id);
                        $offenders[] = $product?->name ?? 'Product #'.$item->product_id;
                    }
                }

                if ($offenders !== []) {
                    throw StockTakeCompletionException::negativeStock($offenders);
                }

                $totalGain = '0.00';
                $totalLoss = '0.00';
                $adjustedCount = 0;
                $countedCount = $items->count();

                foreach ($items as $item) {
                    $delta = Money::subtract((string) $item->counted_qty, (string) $item->system_qty, 3);

                    if (Money::compare($delta, '0', 3) === 0) {
                        continue;
                    }

                    // Apply the delta from the snapshot, never "set to counted":
                    // sales or purchases posted while counting stay reflected.
                    $isGain = Money::compare($delta, '0', 3) > 0;
                    $quantity = $isGain ? $delta : Money::multiply($delta, '-1', 3);
                    $result = $this->adjustStock->execute(
                        $warehouse,
                        [[
                            'product_id' => (int) $item->product_id,
                            'type' => $isGain ? 'in' : 'out',
                            'quantity' => $quantity,
                            'unit_cost' => (string) $item->unit_cost,
                        ]],
                        'stock take '.$lockedTake->take_no,
                        $actor->id,
                        StockTake::class,
                        (int) $lockedTake->id
                    );

                    $movement = $result['movements'][0];
                    $item->adjustment_movement_id = $movement->id;
                    $item->adjusted_at = now();
                    $item->save();

                    $adjustedCount++;
                    $value = Money::round(Money::multiply($quantity, (string) $item->unit_cost, 6), 2);
                    if ($isGain) {
                        $totalGain = Money::add($totalGain, $value, 2);
                    } else {
                        $totalLoss = Money::add($totalLoss, $value, 2);
                    }
                }

                $totalItems = StockTakeItem::where('stock_take_id', $lockedTake->id)->count();
                $skippedCount = $totalItems - $countedCount;

                $lockedTake->status = StockTakeStatus::Completed;
                $lockedTake->completed_by = $actor->id;
                $lockedTake->completed_at = now();
                $lockedTake->counted_items_count = $countedCount;
                $lockedTake->adjusted_items_count = $adjustedCount;
                $lockedTake->total_gain_value = $totalGain;
                $lockedTake->total_loss_value = $totalLoss;
                $lockedTake->save();

                AuditTrail::record($lockedTake, $actor->id, 'stock_take_completed', [
                    'status' => StockTakeStatus::Counting->value,
                    'counted_items_count' => 0,
                    'adjusted_items_count' => 0,
                    'total_gain_value' => '0.00',
                    'total_loss_value' => '0.00',
                ], [
                    'status' => StockTakeStatus::Completed->value,
                    'counted_items_count' => $countedCount,
                    'adjusted_items_count' => $adjustedCount,
                    'skipped_count' => $skippedCount,
                    'total_gain_value' => $totalGain,
                    'total_loss_value' => $totalLoss,
                ]);

                return [
                    'adjusted_count' => $adjustedCount,
                    'skipped_count' => $skippedCount,
                    'gain_value' => $totalGain,
                    'loss_value' => $totalLoss,
                ];
            });
        });
    }
}
