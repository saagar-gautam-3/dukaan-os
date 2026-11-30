<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Actions\Inventory\CancelStockTake;
use App\Actions\Inventory\RecordStockCount;
use App\Actions\Inventory\StartStockTake;
use App\Enums\StockTakeStatus;
use App\Models\AuditLog;
use App\Models\InvoiceSequence;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

class StockTakeAuditAndNumberingTest extends TestCase
{
    use CreatesStockTakeFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownCreatesStockTakeFixture();
        parent::tearDown();
    }

    public function test_audit_events_are_written_for_start_record_and_cancel(): void
    {
        [$shop, $user] = $this->stockTakeShopAndUser();
        $product = $this->stockTakeProduct($shop);
        $this->stockTakeBalance($shop, $product, '3.000');

        $take = app(StartStockTake::class)->execute($shop, $user, []);
        app(RecordStockCount::class)->execute($take, $product, '4.000', $user);
        app(CancelStockTake::class)->execute($take, $user);

        foreach (['stock_take_started', 'stock_take_count_recorded', 'stock_take_cancelled'] as $event) {
            $this->assertSame(1, AuditLog::where('shop_id', $shop->id)->where('event', $event)->count(), $event.' was not audited');
        }
    }

    public function test_take_numbers_are_unique_per_shop_and_sequential(): void
    {
        [$shopA, $userA] = $this->stockTakeShopAndUser();
        $this->stockTakeProduct($shopA);
        $firstA = app(StartStockTake::class)->execute($shopA, $userA, []);
        $firstA->status = StockTakeStatus::Completed;
        $firstA->save();
        $secondA = app(StartStockTake::class)->execute($shopA, $userA, []);

        $shopB = Shop::factory()->create();
        TenantContext::setShop($shopB);
        $productB = TenantContext::runAs($shopB, fn () => Product::factory()->create(['shop_id' => $shopB->id]));
        $userB = User::factory()->create();
        $firstB = app(StartStockTake::class)->execute($shopB, $userB, []);

        $this->assertNotSame($firstA->take_no, $secondA->take_no);
        $this->assertSame(1, (int) substr($firstA->take_no, -6));
        $this->assertSame(2, (int) substr($secondA->take_no, -6));
        $this->assertSame(1, (int) substr($firstB->take_no, -6));
        $this->assertSame(2, (int) InvoiceSequence::withoutGlobalScopes()->where('shop_id', $shopA->id)->where('prefix', 'STK')->value('last_number'));
        $this->assertSame(1, (int) InvoiceSequence::withoutGlobalScopes()->where('shop_id', $shopB->id)->where('prefix', 'STK')->value('last_number'));
        $this->assertSame(1, InvoiceSequence::withoutGlobalScopes()->where('shop_id', $shopA->id)->where('prefix', 'STK')->count());
        $this->assertSame(1, InvoiceSequence::withoutGlobalScopes()->where('shop_id', $shopB->id)->where('prefix', 'STK')->count());
    }
}
