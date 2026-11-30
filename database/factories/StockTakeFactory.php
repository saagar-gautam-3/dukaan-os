<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StockTakeStatus;
use App\Models\Shop;
use App\Models\StockTake;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class StockTakeFactory extends Factory
{
    protected $model = StockTake::class;

    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'take_no' => 'STK-'.fake()->unique()->numerify('######'),
            'status' => StockTakeStatus::Draft,
            'note' => null,
            'started_by' => User::factory(),
            'started_at' => now(),
        ];
    }
}