<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PurchaseStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class PurchaseReturnItemFactory extends Factory
{
    protected $model = PurchaseReturnItem::class;

    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'purchase_item_id' => function (array $attributes): int {
                $shop = $attributes['shop_id'] instanceof Shop
                    ? $attributes['shop_id']
                    : Shop::findOrFail($attributes['shop_id']);

                return TenantContext::runAs($shop, function () use ($shop): int {
                    $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
                    $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
                    $product = Product::factory()->create(['shop_id' => $shop->id]);

                    $purchase = Purchase::create([
                        'shop_id' => $shop->id,
                        'warehouse_id' => $warehouse->id,
                        'supplier_id' => $supplier->id,
                        'purchase_no' => 'PO-'.fake()->unique()->numerify('######'),
                        'status' => PurchaseStatus::Draft,
                        'subtotal' => 1000.00,
                        'tax_total' => 0.00,
                        'discount_total' => 0.00,
                        'grand_total' => 1000.00,
                        'purchase_date' => now()->toDateString(),
                    ]);

                    return PurchaseItem::create([
                        'shop_id' => $shop->id,
                        'purchase_id' => $purchase->id,
                        'product_id' => $product->id,
                        'quantity' => 10.000,
                        'unit_cost' => 100.00,
                        'discount' => 0.00,
                        'line_total' => 1000.00,
                    ])->id;
                });
            },
            'product_id' => function (array $attributes): int {
                $item = PurchaseItem::withoutGlobalScopes()->findOrFail($attributes['purchase_item_id']);

                return (int) $item->product_id;
            },
            'purchase_return_id' => function (array $attributes): int {
                $shop = $attributes['shop_id'] instanceof Shop
                    ? $attributes['shop_id']
                    : Shop::findOrFail($attributes['shop_id']);

                $item = PurchaseItem::withoutGlobalScopes()->findOrFail($attributes['purchase_item_id']);

                return TenantContext::runAs($shop, fn () => PurchaseReturn::factory()->create([
                    'shop_id' => $shop->id,
                    'purchase_id' => $item->purchase_id,
                ])->id);
            },
            'quantity' => '1.000',
            'unit_cost' => '10.00',
            'return_amount' => '10.00',
        ];
    }
}
