<?php

declare(strict_types=1);

namespace Tests\Feature\Purchases;

use App\Enums\ReturnStatus;
use App\Exceptions\ImmutableRecordException;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\Shop;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseReturnImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    public function test_completed_purchase_return_update_throws_immutable_exception(): void
    {
        $pr = PurchaseReturn::factory()->create(['status' => ReturnStatus::Completed]);
        $this->expectException(ImmutableRecordException::class);
        $pr->update(['reason' => 'tampered']);
    }

    public function test_completed_purchase_return_delete_throws_immutable_exception(): void
    {
        $pr = PurchaseReturn::factory()->create(['status' => ReturnStatus::Completed]);
        $this->expectException(ImmutableRecordException::class);
        $pr->delete();
    }

    public function test_completed_purchase_returns_db_total_update_blocked_by_trigger(): void
    {
        $pr = PurchaseReturn::factory()->create(['status' => ReturnStatus::Completed, 'total' => '100.00']);
        $this->expectException(QueryException::class);
        DB::update('UPDATE purchase_returns SET total = ? WHERE id = ?', ['999.00', $pr->id]);
    }

    public function test_completed_purchase_returns_db_purchase_and_shop_update_blocked_by_trigger(): void
    {
        $pr = PurchaseReturn::factory()->create(['status' => ReturnStatus::Completed]);
        $otherShop = Shop::factory()->create();
        $otherPurchase = TenantContext::runAs($otherShop, fn () => Purchase::factory()->create(['shop_id' => $otherShop->id]));
        $this->expectException(QueryException::class);
        DB::update('UPDATE purchase_returns SET purchase_id = ?, shop_id = ? WHERE id = ?', [$otherPurchase->id, $otherShop->id, $pr->id]);
    }

    public function test_completed_purchase_returns_db_delete_blocked_by_trigger(): void
    {
        $pr = PurchaseReturn::factory()->create(['status' => ReturnStatus::Completed]);
        $this->expectException(QueryException::class);
        DB::delete('DELETE FROM purchase_returns WHERE id = ?', [$pr->id]);
    }

    public function test_purchase_return_items_db_update_blocked_by_trigger(): void
    {
        $item = PurchaseReturnItem::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('purchase_return_items')->where('id', $item->id)->update(['quantity' => '999.000']);
    }

    public function test_purchase_return_items_db_delete_blocked_by_trigger(): void
    {
        $item = PurchaseReturnItem::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('purchase_return_items')->where('id', $item->id)->delete();
    }

    public function test_purchase_return_item_model_update_throws_immutable_exception(): void
    {
        $item = PurchaseReturnItem::factory()->create();
        $this->expectException(ImmutableRecordException::class);
        $item->update(['quantity' => '999.000']);
    }

    public function test_purchase_return_item_model_delete_throws_immutable_exception(): void
    {
        $item = PurchaseReturnItem::factory()->create();
        $this->expectException(ImmutableRecordException::class);
        $item->delete();
    }

    public function test_new_purchase_return_triggers_exist_in_information_schema(): void
    {
        $names = DB::table('information_schema.TRIGGERS')
            ->where('TRIGGER_SCHEMA', DB::getDatabaseName())
            ->whereIn('TRIGGER_NAME', [
                'trg_purchase_returns_restrict_update',
                'trg_purchase_returns_prevent_delete',
                'trg_purchase_return_items_prevent_update',
                'trg_purchase_return_items_prevent_delete',
                'trg_stock_takes_restrict_update',
                'trg_stock_takes_prevent_delete',
                'trg_stock_take_items_restrict_update',
                'trg_stock_take_items_prevent_delete',
            ])
            ->pluck('TRIGGER_NAME')
            ->all();
        $this->assertCount(8, $names);

        $total = DB::table('information_schema.TRIGGERS')
            ->where('TRIGGER_SCHEMA', DB::getDatabaseName())
            ->count();
        $this->assertSame(40, (int) $total);
    }
}
