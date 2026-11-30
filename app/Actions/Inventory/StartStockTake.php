<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\StockTakeStatus;
use App\Models\Product;
use App\Models\Shop;
use App\Models\StockBalance;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Models\User;
use App\Services\DocumentSequenceService;
use App\Support\AuditTrail;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StartStockTake
{
    private const MAX_ITEMS = 2000;

    public function __construct(
        protected DocumentSequenceService $documentSequenceService,
    ) {}

    public function handle(mixed ...$args): StockTake
    {
        return $this->execute(...$args);
    }

    /**
     * Start a stock take. Accepts either (Shop, User, options) or an options array.
     *
     * @param  array<string, mixed>|null  $options
     */
    public function execute(
        Shop|array|null $shop = null,
        User|int|null $user = null,
        array|int|null $options = null,
        ?array $productIds = null,
        ?string $note = null
    ): StockTake {
        if (is_array($shop)) {
            $data = $shop;
            $shop = $data['shop'] ?? (TenantContext::has() ? TenantContext::shop() : null);
            $user = $data['user'] ?? $user;
            $options = $data['options'] ?? $data;
        }

        if (! $shop instanceof Shop) {
            $shop = TenantContext::has() ? TenantContext::shop() : null;
        }

        if (! $shop instanceof Shop) {
            throw new InvalidArgumentException(__('errors.tenant_context_missing'));
        }

        if (is_int($options)) {
            $categoryId = $options;
            $options = [];
        } else {
            $categoryId = null;
        }

        if ($options === null) {
            $options = [];
        }

        if ($productIds !== null) {
            $options['product_ids'] = $productIds;
        }

        if ($note !== null) {
            $options['note'] = $note;
        }

        $categoryId ??= isset($options['category_id']) && $options['category_id'] !== ''
            ? (int) $options['category_id']
            : null;
        $selectedProductIds = $options['product_ids'] ?? $options['productIds'] ?? [];
        $selectedProductIds = is_array($selectedProductIds) ? array_values(array_filter($selectedProductIds, static fn ($id) => $id !== null && $id !== '')) : [];
        $noteValue = isset($options['note']) && $options['note'] !== '' ? (string) $options['note'] : null;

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

        return TenantContext::runAs($shop, function () use (
            $shop,
            $actor,
            $categoryId,
            $selectedProductIds,
            $noteValue
        ): StockTake {
            return DB::transaction(function () use (
                $shop,
                $actor,
                $categoryId,
                $selectedProductIds,
                $noteValue
            ): StockTake {
                $openExists = StockTake::where('shop_id', $shop->id)
                    ->whereIn('status', [StockTakeStatus::Draft->value, StockTakeStatus::Counting->value])
                    ->lockForUpdate()
                    ->exists();

                if ($openExists) {
                    throw new InvalidArgumentException(__('errors.stock_take_already_open'));
                }

                $productQuery = Product::where('shop_id', $shop->id)
                    ->where('track_stock', true)
                    ->where('is_active', true);

                if ($categoryId !== null) {
                    $productQuery->where('category_id', $categoryId);
                }

                if ($selectedProductIds !== []) {
                    $productQuery->whereIn('id', $selectedProductIds);
                }

                $count = $productQuery->count();
                if ($count > self::MAX_ITEMS) {
                    throw new InvalidArgumentException(__('errors.stock_take_item_limit_exceeded'));
                }

                $takeNo = $this->documentSequenceService->nextNumber($shop->id, 'STK');

                $take = StockTake::create([
                    'shop_id' => $shop->id,
                    'take_no' => $takeNo,
                    'status' => StockTakeStatus::Draft,
                    'note' => $noteValue,
                    'started_by' => $actor->id,
                    'started_at' => now(),
                ]);

                $productQuery->orderBy('id')->chunk(500, function ($products) use ($take, $shop): void {
                    $balances = StockBalance::where('shop_id', $shop->id)
                        ->whereIn('product_id', $products->pluck('id')->all())
                        ->get(['product_id', 'quantity'])
                        ->groupBy('product_id');

                    $rows = [];
                    foreach ($products as $product) {
                        $systemQty = '0.000';
                        foreach ($balances->get($product->id, []) as $balance) {
                            $systemQty = Money::add($systemQty, (string) $balance->quantity, 3);
                        }

                        $rows[] = [
                            'shop_id' => $shop->id,
                            'stock_take_id' => $take->id,
                            'product_id' => $product->id,
                            'system_qty' => $systemQty,
                            'counted_qty' => null,
                            'difference' => null,
                            'unit_cost' => (string) $product->cost_price,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }

                    StockTakeItem::insert($rows);
                });

                AuditTrail::record($take, $actor->id, 'stock_take_started', null, [
                    'take_no' => $take->take_no,
                    'status' => $take->status->value,
                    'items' => $count,
                    'note' => $take->note,
                ]);

                return $take;
            });
        });
    }
}
