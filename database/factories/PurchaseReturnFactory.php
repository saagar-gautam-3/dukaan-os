<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ReturnStatus;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class PurchaseReturnFactory extends Factory
{
    protected $model = PurchaseReturn::class;

    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'purchase_id' => Purchase::factory(),
            'return_no' => 'PRET-'.fake()->unique()->numerify('####'),
            'status' => ReturnStatus::Completed,
            'total' => '10.00',
            'reason' => 'damaged',
            'processed_at' => now(),
            'processed_by' => User::factory(),
        ];
    }
}
