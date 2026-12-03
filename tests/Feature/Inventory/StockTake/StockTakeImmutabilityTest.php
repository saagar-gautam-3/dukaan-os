<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Enums\StockTakeStatus;
use App\Exceptions\ImmutableRecordException;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

class StockTakeImmutabilityTest extends TestCase
{
    use CreatesStockTakeFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownCreatesStockTakeFixture();
        parent::tearDown();
    }

    public function test_completed_take_model_update_and_delete_are_blocked(): void
    {
        [$shop] = $this->stockTakeShopAndUser();
        $take = StockTake::factory()->create(['shop_id' => $shop->id, 'status' => StockTakeStatus::Completed]);

        try {
            $take->update(['note' => 'tampered']);
            $this->fail('Completed take was updated.');
        } catch (ImmutableRecordException $e) {
            $this->assertSame(__('errors.stock_take_immutable'), $e->getMessage());
        }

        $this->expectException(ImmutableRecordException::class);
        $take->delete();
    }

    public function test_cancelled_take_db_update_and_delete_are_blocked_by_triggers(): void
    {
        [$shop] = $this->stockTakeShopAndUser();
        $take = StockTake::factory()->create(['shop_id' => $shop->id, 'status' => StockTakeStatus::Cancelled]);

        try {
            DB::table('stock_takes')->where('id', $take->id)->update(['note' => 'tampered']);
            $this->fail('Cancelled take was updated via raw SQL.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        $this->expectException(QueryException::class);
        DB::table('stock_takes')->where('id', $take->id)->delete();
    }

    public function test_items_of_completed_take_are_immutable_at_model_and_db_layer(): void
    {
        [$shop] = $this->stockTakeShopAndUser();
        $take = StockTake::factory()->create(['shop_id' => $shop->id, 'status' => StockTakeStatus::Completed]);
        $item = StockTakeItem::factory()->create(['shop_id' => $shop->id, 'stock_take_id' => $take->id]);

        try {
            $item->update(['counted_qty' => '99.000']);
            $this->fail('Item of completed take was updated.');
        } catch (ImmutableRecordException $e) {
            $this->assertSame(__('errors.stock_take_items_immutable'), $e->getMessage());
        }

        try {
            DB::table('stock_take_items')->where('id', $item->id)->update(['counted_qty' => '99.000']);
            $this->fail('Item of completed take was updated via raw SQL.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        $this->expectException(QueryException::class);
        DB::table('stock_take_items')->where('id', $item->id)->delete();
    }

    public function test_open_take_and_items_can_still_be_updated(): void
    {
        [$shop] = $this->stockTakeShopAndUser();
        $take = StockTake::factory()->create(['shop_id' => $shop->id, 'status' => StockTakeStatus::Draft]);
        $item = StockTakeItem::factory()->create(['shop_id' => $shop->id, 'stock_take_id' => $take->id]);

        $take->update(['note' => 'still open']);
        $item->update(['counted_qty' => '11.000', 'difference' => '1.000']);

        $this->assertSame('still open', (string) $take->fresh()->note);
        $this->assertSame('11.000', (string) $item->fresh()->counted_qty);
    }
}
