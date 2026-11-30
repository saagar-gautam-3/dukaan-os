<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Actions\Inventory\RecordStockCount;
use App\Actions\Inventory\StartStockTake;
use App\Models\Product;
use App\Models\Shop;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

class StockTakeTenantIsolationTest extends TestCase
{
    use CreatesStockTakeFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownCreatesStockTakeFixture();
        parent::tearDown();
    }

    public function test_shop_b_cannot_read_or_count_shop_a_stock_take(): void
    {
        [$shopA, $userA] = $this->stockTakeShopAndUser();
        $productA = $this->stockTakeProduct($shopA);
        $takeA = app(StartStockTake::class)->execute($shopA, $userA, []);

        $shopB = Shop::factory()->create();
        $userB = User::factory()->create();
        TenantContext::setShop($shopB);

        $this->assertNull(StockTake::find($takeA->id));
        $this->assertNull(StockTakeItem::where('stock_take_id', $takeA->id)->first());

        $this->expectException(\InvalidArgumentException::class);
        app(RecordStockCount::class)->execute($takeA, $productA, '1.000', $userB);
    }

    public function test_composite_foreign_key_rejects_mismatched_shop_on_items(): void
    {
        [$shopA, $userA] = $this->stockTakeShopAndUser();
        $this->stockTakeProduct($shopA);
        $takeA = app(StartStockTake::class)->execute($shopA, $userA, []);

        $shopB = Shop::factory()->create();
        $productB = TenantContext::runAs($shopB, fn () => Product::factory()->create(['shop_id' => $shopB->id]));

        $this->expectException(QueryException::class);
        DB::table('stock_take_items')->insert([
            'shop_id' => $shopB->id,
            'stock_take_id' => $takeA->id,
            'product_id' => $productB->id,
            'system_qty' => '0.000',
            'unit_cost' => '0.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
