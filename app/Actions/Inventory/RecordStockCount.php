<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\StockTakeStatus;
use App\Models\Product;
use App\Models\Shop;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Models\User;
use App\Support\AuditTrail;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RecordStockCount
{
    public function handle(mixed ...$args): StockTakeItem
    {
        return $this->execute(...$args);
    }

    public function execute(
        StockTake|array|null $take = null,
        Product|int|null $product = null,
        string|int|float|null $countedQty = null,
        User|int|null $user = null
    ): StockTakeItem {
        if (is_array($take)) {
            $data = $take;
            $take = $data['take'] ?? $data['stock_take'] ?? null;
            $product = $data['product'] ?? $product;
            $countedQty = $data['counted_qty'] ?? $data['countedQty'] ?? $countedQty;
            $user = $data['user'] ?? $user;
        }

        if (! $take instanceof StockTake) {
            throw new InvalidArgumentException(__('errors.stock_take_not_found'));
        }

        if (is_int($product)) {
            $product = Product::findOrFail($product);
        }

        if (! $product instanceof Product) {
            throw new InvalidArgumentException(__('errors.stock_take_item_not_found'));
        }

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

        $isClearing = $countedQty === null || $countedQty === '';

        if (! $isClearing) {
            $raw = trim((string) $countedQty);
            if (! preg_match('/^\d+(\.\d{1,3})?$/', $raw)) {
                throw new InvalidArgumentException(__('errors.counted_qty_invalid'));
            }
            if (Money::compare($raw, '0', 3) < 0) {
                throw new InvalidArgumentException(__('errors.counted_qty_invalid'));
            }
            $countedQty = Money::round($raw, 3);
        } else {
            $countedQty = null;
        }

        if (TenantContext::has() && (int) TenantContext::getShopId() !== (int) $take->shop_id) {
            throw new InvalidArgumentException(__('errors.tenant_context_missing'));
        }

        $shop = Shop::findOrFail($take->shop_id);

        return TenantContext::runAs($shop, function () use (
            $take,
            $product,
            $countedQty,
            $isClearing,
            $actor
        ): StockTakeItem {
            return DB::transaction(function () use (
                $take,
                $product,
                $countedQty,
                $isClearing,
                $actor
            ): StockTakeItem {
                /** @var StockTake $lockedTake */
                $lockedTake = StockTake::where('id', $take->id)->lockForUpdate()->firstOrFail();

                if (! $lockedTake->isOpen()) {
                    throw new InvalidArgumentException(__('errors.stock_take_not_open'));
                }

                /** @var StockTakeItem|null $item */
                $item = StockTakeItem::where('stock_take_id', $lockedTake->id)
                    ->where('product_id', $product->id)
                    ->lockForUpdate()
                    ->first();

                if (! $item instanceof StockTakeItem) {
                    throw new InvalidArgumentException(__('errors.stock_take_item_not_found'));
                }

                $previousCount = $item->counted_qty === null ? null : (string) $item->counted_qty;

                if ($isClearing) {
                    $item->counted_qty = null;
                    $item->difference = null;
                } else {
                    $item->counted_qty = $countedQty;
                    $item->difference = Money::subtract((string) $countedQty, (string) $item->system_qty, 3);
                }

                if ($item->isDirty()) {
                    $item->save();

                    if (! $isClearing && $lockedTake->status === StockTakeStatus::Draft) {
                        $lockedTake->status = StockTakeStatus::Counting;
                        $lockedTake->save();
                    }

                    AuditTrail::record($item, $actor->id, $isClearing ? 'stock_take_count_cleared' : 'stock_take_count_recorded', [
                        'counted_qty' => $previousCount,
                    ], [
                        'counted_qty' => $item->counted_qty === null ? null : (string) $item->counted_qty,
                        'difference' => $item->difference === null ? null : (string) $item->difference,
                    ]);
                }

                return $item;
            });
        });
    }
}
