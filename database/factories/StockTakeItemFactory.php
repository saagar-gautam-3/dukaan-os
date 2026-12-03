<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\Shop;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class StockTakeItemFactory extends Factory
{
    protected $model = StockTakeItem::class;

    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'stock_take_id' => function (array $attributes): int {
                $shop = $attributes['shop_id'] instanceof Shop
                    ? $attributes['shop_id']
                    : Shop::findOrFail($attributes['shop_id']);

                return TenantContext::runAs($shop, fn () => StockTake::factory()->create(['shop_id' => $shop->id])->id);
            },
            'product_id' => function (array $attributes): int {
                $shop = $attributes['shop_id'] instanceof Shop
                    ? $attributes['shop_id']
                    : Shop::findOrFail($attributes['shop_id']);

                return TenantContext::runAs($shop, fn () => Product::factory()->create(['shop_id' => $shop->id, 'track_stock' => true, 'is_active' => true])->id);
            },
            'system_qty' => '10.000',
            'counted_qty' => null,
            'difference' => null,
            'unit_cost' => '100.00',
        ];
    }
}
