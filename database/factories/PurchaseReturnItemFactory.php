<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

class PurchaseReturnItemFactory extends Factory
{
    protected $model = PurchaseReturnItem::class;

    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'purchase_return_id' => PurchaseReturn::factory(),
            'purchase_item_id' => PurchaseItem::factory(),
            'product_id' => Product::factory(),
            'quantity' => '1.000',
            'unit_cost' => '10.00',
            'return_amount' => '10.00',
        ];
    }
}
