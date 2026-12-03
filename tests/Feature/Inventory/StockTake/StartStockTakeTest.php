<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Actions\Inventory\StartStockTake;
use App\Enums\StockTakeStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use App\Models\Unit;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

class StartStockTakeTest extends TestCase
{
    use CreatesStockTakeFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownCreatesStockTakeFixture();
        parent::tearDown();
    }

    public function test_start_snapshots_system_quantity_and_unit_cost(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $product = $this->stockTakeProduct($shop, ['cost_price' => '123.45']);
        $this->stockTakeBalance($shop, $product, '12.500');

        $take = app(StartStockTake::class)->execute($shop, $user, []);

        $this->assertDatabaseHas('stock_take_items', [
            'shop_id' => $shop->id,
            'stock_take_id' => $take->id,
            'product_id' => $product->id,
            'system_qty' => '12.500',
            'counted_qty' => null,
            'difference' => null,
            'unit_cost' => '123.45',
        ]);
        $this->assertSame('draft', (string) $take->status->value);
        $this->assertSame($user->id, (int) $take->started_by);
        $this->assertNotNull($take->started_at);
    }

    public function test_start_excludes_untracked_inactive_and_other_shop_products(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $included = $this->stockTakeProduct($shop);
        $untracked = $this->stockTakeProduct($shop, ['sku' => 'UNTRACKED', 'track_stock' => false]);
        $inactive = $this->stockTakeProduct($shop, ['sku' => 'INACTIVE', 'is_active' => false]);

        $otherShop = Shop::factory()->create();
        $otherProduct = TenantContext::runAs($otherShop, fn () => Product::factory()->create([
            'shop_id' => $otherShop->id,
            'sku' => 'OTHER',
        ]));

        $take = app(StartStockTake::class)->execute($shop, $user, []);

        $ids = $take->items()->pluck('product_id')->all();
        $this->assertContains($included->id, $ids);
        $this->assertNotContains($untracked->id, $ids);
        $this->assertNotContains($inactive->id, $ids);
        $this->assertNotContains($otherProduct->id, $ids);
    }

    public function test_second_open_stock_take_is_rejected(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $this->stockTakeProduct($shop);

        app(StartStockTake::class)->execute($shop, $user, []);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(__('errors.stock_take_already_open'));

        app(StartStockTake::class)->execute($shop, $user, []);
    }

    public function test_more_than_two_thousand_products_is_rejected(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $unit = TenantContext::runAs($shop, fn () => Unit::factory()->create());
        $rows = [];
        for ($i = 1; $i <= 2001; $i++) {
            $rows[] = [
                'shop_id' => $shop->id,
                'unit_id' => $unit->id,
                'sku' => 'BULK-'.$i,
                'name' => 'Bulk '.$i,
                'cost_price' => '1.00',
                'selling_price' => '2.00',
                'track_stock' => 1,
                'low_stock_threshold' => '0.000',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('products')->insert($rows);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(__('errors.stock_take_item_limit_exceeded'));

        app(StartStockTake::class)->execute($shop, $user, []);
    }

    public function test_category_and_product_id_filters_are_applied(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $category = TenantContext::runAs($shop, fn () => Category::factory()->create(['shop_id' => $shop->id]));
        $wanted = $this->stockTakeProduct($shop, ['category_id' => $category->id, 'sku' => 'WANT']);
        $other = $this->stockTakeProduct($shop, ['sku' => 'OTHER']);

        $take = app(StartStockTake::class)->execute($shop, $user, ['category_id' => $category->id]);
        $this->assertSame([$wanted->id], $take->items()->pluck('product_id')->all());

        $take->status = StockTakeStatus::Cancelled;
        $take->save();

        $take2 = app(StartStockTake::class)->execute($shop, $user, ['product_ids' => [$other->id]]);
        $this->assertSame([$other->id], $take2->items()->pluck('product_id')->all());
    }
}
