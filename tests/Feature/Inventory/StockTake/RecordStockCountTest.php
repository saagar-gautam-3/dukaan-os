<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Actions\Inventory\RecordStockCount;
use App\Actions\Inventory\StartStockTake;
use App\Enums\StockTakeStatus;
use App\Models\StockTake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

class RecordStockCountTest extends TestCase
{
    use CreatesStockTakeFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownCreatesStockTakeFixture();
        parent::tearDown();
    }

    private function openTakeWithProduct(): array
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $product = $this->stockTakeProduct($shop, ['cost_price' => '50.00']);
        $this->stockTakeBalance($shop, $product, '8.000');
        $take = app(StartStockTake::class)->execute($shop, $user, []);

        return [$shop, $user, $product, $take];
    }

    public function test_record_count_happy_path_and_transitions_to_counting(): void
    {
        [, $user, $product, $take] = $this->openTakeWithProduct();

        $item = app(RecordStockCount::class)->execute($take, $product, '10.000', $user);

        $this->assertSame('10.000', (string) $item->counted_qty);
        $this->assertSame('2.000', (string) $item->difference);
        $this->assertSame(StockTakeStatus::Counting, $take->fresh()->status);
    }

    public function test_record_count_keeps_three_decimal_precision(): void
    {
        [, $user, $product, $take] = $this->openTakeWithProduct();

        $item = app(RecordStockCount::class)->execute($take, $product, '7.125', $user);

        $this->assertSame('7.125', (string) $item->counted_qty);
        $this->assertSame('-0.875', (string) $item->difference);
    }

    public function test_negative_count_is_rejected(): void
    {
        [, $user, $product, $take] = $this->openTakeWithProduct();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(__('errors.counted_qty_invalid'));

        app(RecordStockCount::class)->execute($take, $product, '-1.000', $user);
    }

    public function test_more_than_three_decimals_is_rejected(): void
    {
        [, $user, $product, $take] = $this->openTakeWithProduct();

        $this->expectException(InvalidArgumentException::class);
        app(RecordStockCount::class)->execute($take, $product, '1.2345', $user);
    }

    public function test_repeat_of_same_count_is_idempotent(): void
    {
        [, $user, $product, $take] = $this->openTakeWithProduct();

        $first = app(RecordStockCount::class)->execute($take, $product, '9.000', $user);
        $second = app(RecordStockCount::class)->execute($take, $product, '9.000', $user);

        $this->assertSame((int) $first->id, (int) $second->id);
        $this->assertSame('1.000', (string) $second->difference);
        $this->assertSame(1, $take->items()->count());
    }

    public function test_count_can_be_cleared_while_open(): void
    {
        [, $user, $product, $take] = $this->openTakeWithProduct();

        app(RecordStockCount::class)->execute($take, $product, '9.000', $user);
        $item = app(RecordStockCount::class)->execute($take, $product, null, $user);

        $this->assertNull($item->counted_qty);
        $this->assertNull($item->difference);
    }

    public function test_completed_and_cancelled_takes_reject_counts(): void
    {
        [, $user, $product, $take] = $this->openTakeWithProduct();

        $take->status = StockTakeStatus::Completed;
        $take->save();

        try {
            app(RecordStockCount::class)->execute($take, $product, '5.000', $user);
            $this->fail('Completed stock take accepted a count.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(__('errors.stock_take_not_open'), $e->getMessage());
        }

        $take2 = StockTake::factory()->create(['shop_id' => $take->shop_id, 'status' => StockTakeStatus::Cancelled]);
        $this->expectException(InvalidArgumentException::class);
        app(RecordStockCount::class)->execute($take2, $product, '5.000', $user);
    }

    public function test_product_not_in_take_is_rejected(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $included = $this->stockTakeProduct($shop, ['sku' => 'IN']);
        $excluded = $this->stockTakeProduct($shop, ['sku' => 'OUT']);
        $take = app(StartStockTake::class)->execute($shop, $user, ['product_ids' => [$included->id]]);

        $this->expectException(InvalidArgumentException::class);
        app(RecordStockCount::class)->execute($take, $excluded, '1.000', $user);
    }
}
