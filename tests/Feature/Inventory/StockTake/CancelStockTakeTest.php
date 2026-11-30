<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Actions\Inventory\CancelStockTake;
use App\Actions\Inventory\RecordStockCount;
use App\Actions\Inventory\StartStockTake;
use App\Enums\StockTakeStatus;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

class CancelStockTakeTest extends TestCase
{
    use CreatesStockTakeFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownCreatesStockTakeFixture();
        parent::tearDown();
    }

    public function test_cancel_marks_take_cancelled_without_touching_stock(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $product = $this->stockTakeProduct($shop);
        $balance = $this->stockTakeBalance($shop, $product, '12.500');
        $movementsBefore = StockMovement::count();

        $take = app(StartStockTake::class)->execute($shop, $user, []);
        app(RecordStockCount::class)->execute($take, $product, '11.000', $user);
        $take = app(CancelStockTake::class)->execute($take, $user);

        $this->assertSame(StockTakeStatus::Cancelled, $take->status);
        $this->assertNotNull($take->cancelled_at);
        $this->assertSame('12.500', (string) $balance->fresh()->quantity);
        $this->assertSame($movementsBefore, StockMovement::count());
        $this->assertSame(0, DB::table('stock_movements')->where('reference_type', 'stock_take')->count());
    }

    public function test_cancel_rejects_completed_take(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $this->stockTakeProduct($shop);
        $take = app(StartStockTake::class)->execute($shop, $user, []);
        $take->status = StockTakeStatus::Completed;
        $take->save();

        $this->expectException(InvalidArgumentException::class);
        app(CancelStockTake::class)->execute($take, $user);
    }

    public function test_start_record_and_cancel_leave_stock_balances_and_movements_untouched(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $product = $this->stockTakeProduct($shop);
        $balance = $this->stockTakeBalance($shop, $product, '20.000');
        $balancesBefore = DB::table('stock_balances')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all();
        $movementsBefore = DB::table('stock_movements')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all();

        $take = app(StartStockTake::class)->execute($shop, $user, []);
        app(RecordStockCount::class)->execute($take, $product, '18.000', $user);
        app(CancelStockTake::class)->execute($take, $user);

        $this->assertSame($balancesBefore, DB::table('stock_balances')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all());
        $this->assertSame($movementsBefore, DB::table('stock_movements')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all());
        $this->assertSame('20.000', (string) $balance->fresh()->quantity);
    }
}
