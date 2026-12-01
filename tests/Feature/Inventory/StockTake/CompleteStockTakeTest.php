<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Actions\Inventory\AdjustStock;
use App\Actions\Inventory\CancelStockTake;
use App\Actions\Inventory\CompleteStockTake;
use App\Actions\Inventory\RecordStockCount;
use App\Actions\Inventory\StartStockTake;
use App\Enums\MovementType;
use App\Enums\StockTakeStatus;
use App\Exceptions\StockTakeCompletionException;
use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

class CompleteStockTakeTest extends TestCase
{
    use CreatesStockTakeFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownCreatesStockTakeFixture();
        parent::tearDown();
    }

    /**
     * @param  array<int, array<string, mixed>>  $definitions
     * @return array{0: StockTake, 1: Warehouse}
     */
    private function countingTake(Shop $shop, User $user, array $definitions, ?Warehouse $warehouse = null): array
    {
        $warehouse ??= $this->stockTakeWarehouse($shop);
        $take = TenantContext::runAs($shop, fn () => StockTake::factory()->create([
            'shop_id' => $shop->id,
            'status' => StockTakeStatus::Counting,
            'started_by' => $user->id,
            'started_at' => now(),
        ]));

        foreach ($definitions as $definition) {
            $product = $this->stockTakeProduct($shop, array_filter([
                'cost_price' => $definition['cost'] ?? '10.00',
                'sku' => $definition['sku'] ?? null,
            ]));
            $systemQty = (string) $definition['system'];
            $hasCount = array_key_exists('counted', $definition) && $definition['counted'] !== null;
            $countedQty = $hasCount ? (string) $definition['counted'] : null;

            if (array_key_exists('balance', $definition)) {
                $this->stockTakeWarehouseBalance($shop, $warehouse, $product, (string) $definition['balance']);
            }

            TenantContext::runAs($shop, fn () => StockTakeItem::factory()->create([
                'shop_id' => $shop->id,
                'stock_take_id' => $take->id,
                'product_id' => $product->id,
                'system_qty' => $systemQty,
                'counted_qty' => $countedQty,
                'difference' => $hasCount ? Money::subtract($countedQty, $systemQty, 3) : null,
                'unit_cost' => (string) ($definition['cost'] ?? '10.00'),
            ]));
        }

        return [$take, $warehouse];
    }

    public function test_completion_applies_gain_loss_and_ignores_zero_and_uncounted_items(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        [$take, $warehouse] = $this->countingTake($shop, $user, [
            ['sku' => 'GAIN', 'system' => '10.000', 'counted' => '12.333', 'cost' => '1.50', 'balance' => '10.000'],
            ['sku' => 'LOSS', 'system' => '10.000', 'counted' => '9.000', 'cost' => '2.00', 'balance' => '10.000'],
            ['sku' => 'ZERO', 'system' => '10.000', 'counted' => '10.000', 'cost' => '3.00', 'balance' => '10.000'],
            ['sku' => 'SKIP', 'system' => '10.000', 'counted' => null, 'cost' => '4.00', 'balance' => '10.000'],
        ]);

        $result = app(CompleteStockTake::class)->execute($take, $user);

        $this->assertSame(2, $result['adjusted_count']);
        $this->assertSame(1, $result['skipped_count']);
        $this->assertSame('3.50', $result['gain_value']);
        $this->assertSame('2.00', $result['loss_value']);
        $this->assertSame(2, StockMovement::where('reference_type', StockTake::class)->where('reference_id', $take->id)->count());
        $this->assertSame(1, StockMovement::where('product_id', $take->items()->orderBy('product_id')->first()->product_id)->where('movement_type', MovementType::AdjustmentIn)->count());
        $this->assertSame(1, StockMovement::where('movement_type', MovementType::AdjustmentOut)->count());

        $items = $take->items()->orderBy('product_id')->get();
        $this->assertSame('12.333', (string) StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $items[0]->product_id)->value('quantity'));
        $this->assertSame('9.000', (string) StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $items[1]->product_id)->value('quantity'));
        $this->assertSame('10.000', (string) StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $items[2]->product_id)->value('quantity'));
        $this->assertSame('10.000', (string) StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $items[3]->product_id)->value('quantity'));

        $this->assertNotNull($items[0]->adjustment_movement_id);
        $this->assertNotNull($items[1]->adjustment_movement_id);
        $this->assertNull($items[2]->adjustment_movement_id);
        $this->assertNull($items[3]->adjustment_movement_id);
        $this->assertSame($shop->id, (int) StockMovement::findOrFail($items[0]->adjustment_movement_id)->shop_id);

        $fresh = $take->fresh();
        $this->assertSame(StockTakeStatus::Completed, $fresh->status);
        $this->assertSame(3, $fresh->counted_items_count);
        $this->assertSame(2, $fresh->adjusted_items_count);
        $this->assertSame('3.50', (string) $fresh->total_gain_value);
        $this->assertSame('2.00', (string) $fresh->total_loss_value);
        $this->assertSame($user->id, (int) $fresh->completed_by);
        $this->assertNotNull($fresh->completed_at);
    }

    public function test_value_totals_round_decimal_quantities_without_floats(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        [$take] = $this->countingTake($shop, $user, [
            ['sku' => 'DECIMAL', 'system' => '5.000', 'counted' => '5.333', 'cost' => '3.00', 'balance' => '5.000'],
        ]);

        $result = app(CompleteStockTake::class)->execute($take, $user);

        $this->assertSame('1.00', $result['gain_value']);
        $this->assertSame('0.00', $result['loss_value']);
        $this->assertSame('1.00', (string) $take->fresh()->total_gain_value);
    }

    public function test_delta_preserves_stock_movements_made_during_counting(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $warehouse = $this->stockTakeWarehouse($shop);
        $product = $this->stockTakeProduct($shop, ['cost_price' => '2.00', 'sku' => 'DELTA']);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $product, '10.000');

        $take = app(StartStockTake::class)->execute($shop, $user, []);
        app(RecordStockCount::class)->execute($take, $product, '9.000', $user);
        app(AdjustStock::class)->execute($warehouse, [[
            'product_id' => $product->id,
            'type' => 'out',
            'quantity' => '2.000',
            'unit_cost' => '2.00',
        ]], 'sale', $user->id);

        $this->assertSame('8.000', (string) $product->stockBalances()->where('warehouse_id', $warehouse->id)->value('quantity'));

        app(CompleteStockTake::class)->execute($take, $user);

        $this->assertSame('7.000', (string) StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('quantity'));
        $takeMovement = StockMovement::where('reference_type', StockTake::class)->where('reference_id', $take->id)->firstOrFail();
        $this->assertSame('-1.000', (string) $takeMovement->quantity);
        $this->assertSame(1, StockMovement::where('notes', 'like', '%sale%')->count());
    }

    public function test_negative_delta_aborts_all_adjustments_even_when_negative_stock_is_allowed(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser(['settings' => ['allow_negative_stock' => true]]);
        [$take] = $this->countingTake($shop, $user, [
            ['sku' => 'FIRST-GAIN', 'system' => '1.000', 'counted' => '3.000', 'cost' => '1.00', 'balance' => '1.000'],
            ['sku' => 'BAD-LOSS', 'system' => '10.000', 'counted' => '1.000', 'cost' => '1.00', 'balance' => '2.000'],
        ]);
        $movementsBefore = StockMovement::count();
        $balancesBefore = DB::table('stock_balances')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all();
        $names = $take->items()->orderBy('product_id')->get()->map(fn (StockTakeItem $item): string => $item->product->name)->all();
        array_shift($names);

        try {
            app(CompleteStockTake::class)->execute($take, $user);
            $this->fail('Negative-stock completion was allowed.');
        } catch (StockTakeCompletionException $e) {
            $this->assertSame(StockTakeCompletionException::negativeStock($names)->getMessage(), $e->getMessage());
        }

        $this->assertSame($movementsBefore, StockMovement::count());
        $this->assertSame($balancesBefore, DB::table('stock_balances')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all());
        $this->assertSame(StockTakeStatus::Counting, $take->fresh()->status);
        $this->assertSame(0, StockTakeItem::where('stock_take_id', $take->id)->whereNotNull('adjustment_movement_id')->count());
    }

    public function test_draft_with_no_counts_cannot_be_completed(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $take = TenantContext::runAs($shop, fn () => StockTake::factory()->create([
            'shop_id' => $shop->id,
            'status' => StockTakeStatus::Draft,
            'started_by' => $user->id,
        ]));

        $this->expectException(StockTakeCompletionException::class);
        $this->expectExceptionMessage(__('errors.stock_take_no_counts'));

        app(CompleteStockTake::class)->execute($take, $user);
    }

    public function test_completed_and_cancelled_takes_cannot_be_completed_again(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();

        foreach ([
            [StockTakeStatus::Completed, __('errors.stock_take_already_completed')],
            [StockTakeStatus::Cancelled, __('errors.stock_take_cancelled')],
        ] as [$status, $message]) {
            $take = TenantContext::runAs($shop, fn () => StockTake::factory()->create([
                'shop_id' => $shop->id,
                'status' => $status,
                'started_by' => $user->id,
            ]));

            try {
                app(CompleteStockTake::class)->execute($take, $user);
                $this->fail('A closed stock take was completed.');
            } catch (StockTakeCompletionException $e) {
                $this->assertSame($message, $e->getMessage());
            }
        }

        $this->assertSame(StockTakeStatus::Cancelled, $take->fresh()->status);
    }

    public function test_double_complete_is_serialized_by_row_lock_and_creates_one_movement_set(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        [$take] = $this->countingTake($shop, $user, [
            ['sku' => 'ONCE', 'system' => '4.000', 'counted' => '5.000', 'cost' => '2.00', 'balance' => '4.000'],
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(CompleteStockTake::class)->execute($take, $user);
        $lockedQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query): bool => str_contains(strtolower($query), 'for update') && str_contains(strtolower($query), 'stock_takes'));
        DB::disableQueryLog();

        $this->assertNotEmpty($lockedQueries->all());
        $this->assertSame(1, StockMovement::where('reference_type', StockTake::class)->where('reference_id', $take->id)->count());

        try {
            app(CompleteStockTake::class)->execute($take, $user);
            $this->fail('Second completion was accepted.');
        } catch (StockTakeCompletionException $e) {
            $this->assertSame(__('errors.stock_take_already_completed'), $e->getMessage());
        }

        $this->assertSame(1, StockMovement::where('reference_type', StockTake::class)->where('reference_id', $take->id)->count());
    }

    public function test_completion_writes_one_audit_event_with_totals_and_counts(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        [$take] = $this->countingTake($shop, $user, [
            ['sku' => 'AUDIT-GAIN', 'system' => '2.000', 'counted' => '3.000', 'cost' => '1.25', 'balance' => '2.000'],
            ['sku' => 'AUDIT-LOSS', 'system' => '2.000', 'counted' => '1.000', 'cost' => '2.00', 'balance' => '2.000'],
            ['sku' => 'AUDIT-SKIP', 'system' => '2.000', 'counted' => null, 'cost' => '3.00', 'balance' => '2.000'],
        ]);

        $result = app(CompleteStockTake::class)->execute($take, $user);
        $log = AuditLog::where('shop_id', $shop->id)->where('event', 'stock_take_completed')->firstOrFail();

        $this->assertSame(1, AuditLog::where('shop_id', $shop->id)->where('event', 'stock_take_completed')->count());
        $this->assertEqualsCanonicalizing([
            'status' => StockTakeStatus::Completed->value,
            'counted_items_count' => 2,
            'adjusted_items_count' => 2,
            'skipped_count' => 1,
            'total_gain_value' => $result['gain_value'],
            'total_loss_value' => $result['loss_value'],
        ], $log->new_values);
    }

    public function test_completed_take_and_items_are_immutable_after_completion(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        [$take] = $this->countingTake($shop, $user, [
            ['sku' => 'LOCKED', 'system' => '3.000', 'counted' => '4.000', 'cost' => '1.00', 'balance' => '3.000'],
        ]);

        app(CompleteStockTake::class)->execute($take, $user);
        $item = $take->items()->firstOrFail();

        try {
            DB::table('stock_takes')->where('id', $take->id)->update(['note' => 'tampered']);
            $this->fail('Completed take was updated.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        $this->expectException(QueryException::class);
        DB::table('stock_take_items')->where('id', $item->id)->delete();
    }

    public function test_shop_b_cannot_complete_shop_a_take(): void
    {
        [$shopA, $userA] = $this->stockTakeShopAndUser();
        [$take] = $this->countingTake($shopA, $userA, [
            ['sku' => 'FOREIGN', 'system' => '3.000', 'counted' => '4.000', 'cost' => '1.00', 'balance' => '3.000'],
        ]);

        TenantContext::reset();
        [$shopB] = $this->stockTakeShopAndUser();
        $userB = User::factory()->create();

        try {
            app(CompleteStockTake::class)->execute($take, $userB);
            $this->fail('Cross-tenant completion was accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(__('errors.tenant_context_missing'), $e->getMessage());
        }

        $this->assertSame(StockTakeStatus::Counting, $take->fresh()->status);
        $this->assertSame(0, StockMovement::where('shop_id', $shopA->id)->count());
        $this->assertSame(0, StockMovement::where('shop_id', $shopB->id)->count());
    }

    public function test_cancelled_take_remains_cancelled_and_unadjusted(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $warehouse = $this->stockTakeWarehouse($shop);
        $product = $this->stockTakeProduct($shop, ['sku' => 'CANCEL', 'cost_price' => '1.00']);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $product, '5.000');

        $take = app(StartStockTake::class)->execute($shop, $user, []);
        app(RecordStockCount::class)->execute($take, $product, '6.000', $user);
        app(CancelStockTake::class)->execute($take, $user);

        $this->expectException(StockTakeCompletionException::class);
        app(CompleteStockTake::class)->execute($take, $user);
    }

    public function test_stock_take_gain_and_loss_do_not_change_average_cost(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $product = $this->stockTakeProduct($shop, ['cost_price' => '1.50']);
        $warehouse = $this->stockTakeWarehouse($shop);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $product, '10.000');
        // Set a non-equal average cost on the balance.
        $balance = StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->firstOrFail();
        $balance->average_cost = '5.00';
        $balance->save();

        $take = TenantContext::runAs($shop, fn () => StockTake::factory()->create([
            'shop_id' => $shop->id,
            'status' => StockTakeStatus::Counting,
            'started_by' => $user->id,
            'started_at' => now(),
        ]));

        // gain item
        TenantContext::runAs($shop, fn () => StockTakeItem::factory()->create([
            'shop_id' => $shop->id,
            'stock_take_id' => $take->id,
            'product_id' => $product->id,
            'system_qty' => '10.000',
            'counted_qty' => '12.000',
            'difference' => '2.000',
            'unit_cost' => '1.50',
        ]));

        app(CompleteStockTake::class)->execute($take, $user);

        $this->assertSame('5.00', (string) StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('average_cost'));
    }

    public function test_stock_take_loss_does_not_change_average_cost(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $product = $this->stockTakeProduct($shop, ['cost_price' => '2.00']);
        $warehouse = $this->stockTakeWarehouse($shop);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $product, '10.000');
        $balance = StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->firstOrFail();
        $balance->average_cost = '7.25';
        $balance->save();

        $take = TenantContext::runAs($shop, fn () => StockTake::factory()->create([
            'shop_id' => $shop->id,
            'status' => StockTakeStatus::Counting,
            'started_by' => $user->id,
            'started_at' => now(),
        ]));

        TenantContext::runAs($shop, fn () => StockTakeItem::factory()->create([
            'shop_id' => $shop->id,
            'stock_take_id' => $take->id,
            'product_id' => $product->id,
            'system_qty' => '10.000',
            'counted_qty' => '8.000',
            'difference' => '-2.000',
            'unit_cost' => '2.00',
        ]));

        app(CompleteStockTake::class)->execute($take, $user);

        $this->assertSame('7.25', (string) StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('average_cost'));
    }
}
