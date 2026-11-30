<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Enums\StockTakeStatus;
use App\Models\Product;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Models\User;
use App\Services\Inventory\StockTakeVarianceService;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

class StockTakeVarianceServiceTest extends TestCase
{
    use CreatesStockTakeFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownCreatesStockTakeFixture();
        parent::tearDown();
    }

    /** @return array{0: Shop, 1: User, 2: StockTake, 3: array<string, Product>} */
    private function takeWithVariances(StockTakeStatus $status = StockTakeStatus::Counting, array $attributes = []): array
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $take = TenantContext::runAs($shop, fn () => StockTake::factory()->create(array_merge([
            'shop_id' => $shop->id,
            'status' => $status,
            'started_by' => $user->id,
        ], $attributes)));

        $definitions = [
            'gain' => ['sku' => 'VAR-GAIN', 'system' => '10.000', 'counted' => '12.000', 'cost' => '1.00'],
            'loss' => ['sku' => 'VAR-LOSS', 'system' => '10.000', 'counted' => '7.000', 'cost' => '5.00'],
            'zero' => ['sku' => 'VAR-ZERO', 'system' => '10.000', 'counted' => '10.000', 'cost' => '2.00'],
            'uncounted' => ['sku' => 'VAR-NULL', 'system' => '10.000', 'counted' => null, 'cost' => '2.00'],
        ];
        $products = [];

        foreach ($definitions as $key => $definition) {
            $products[$key] = $this->stockTakeProduct($shop, [
                'sku' => $definition['sku'],
                'cost_price' => $definition['cost'],
            ]);
            TenantContext::runAs($shop, fn () => StockTakeItem::factory()->create([
                'shop_id' => $shop->id,
                'stock_take_id' => $take->id,
                'product_id' => $products[$key]->id,
                'system_qty' => $definition['system'],
                'counted_qty' => $definition['counted'],
                'difference' => $definition['counted'] === null ? null : Money::subtract($definition['counted'], $definition['system'], 3),
                'unit_cost' => $definition['cost'],
            ]));
        }

        return [$shop, $user, $take, $products];
    }

    public function test_preview_rows_are_sorted_by_absolute_variance_with_uncounted_last(): void
    {
        [, , $take, $products] = $this->takeWithVariances();

        $result = app(StockTakeVarianceService::class)->handle($take);

        $this->assertSame([
            $products['loss']->id,
            $products['gain']->id,
            $products['zero']->id,
            $products['uncounted']->id,
        ], array_column($result['rows'], 'product_id'));
        $this->assertSame('-15.00', $result['rows'][0]['variance_value']);
        $this->assertSame('2.00', $result['rows'][1]['variance_value']);
        $this->assertSame('0.00', $result['rows'][2]['variance_value']);
        $this->assertNull($result['rows'][3]['counted_qty']);
        $this->assertNull($result['rows'][3]['difference']);
        $this->assertNull($result['rows'][3]['variance_value']);
        $this->assertSame([
            'counted_items_count' => 3,
            'adjusted_items_count' => 2,
            'skipped_count' => 1,
            'total_gain_value' => '2.00',
            'total_loss_value' => '15.00',
            'net_value' => '-13.00',
        ], $result['totals']);
    }

    public function test_completed_take_uses_stored_totals_and_counts(): void
    {
        [, , $take] = $this->takeWithVariances(StockTakeStatus::Completed, [
            'total_gain_value' => '3.50',
            'total_loss_value' => '1.25',
            'counted_items_count' => 4,
            'adjusted_items_count' => 3,
        ]);

        $result = app(StockTakeVarianceService::class)->handle($take);

        $this->assertSame('3.50', $result['totals']['total_gain_value']);
        $this->assertSame('1.25', $result['totals']['total_loss_value']);
        $this->assertSame('2.25', $result['totals']['net_value']);
        $this->assertSame(4, $result['totals']['counted_items_count']);
        $this->assertSame(3, $result['totals']['adjusted_items_count']);
        $this->assertSame(0, $result['totals']['skipped_count']);
    }

    public function test_service_is_tenant_scoped(): void
    {
        [, , $take] = $this->takeWithVariances();
        TenantContext::reset();
        [$shopB] = $this->stockTakeShopAndUser();

        $this->assertSame($shopB->id, TenantContext::getShopId());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(__('errors.stock_take_not_found'));

        app(StockTakeVarianceService::class)->handle($take);
    }
}
