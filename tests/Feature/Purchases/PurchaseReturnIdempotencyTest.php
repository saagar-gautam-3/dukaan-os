<?php

declare(strict_types=1);

namespace Tests\Feature\Purchases;

use App\Actions\Inventory\ReturnPurchase;
use App\Enums\PurchaseStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\Shop;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierLedgerEntry;
use App\Models\User;
use App\Models\Warehouse;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseReturnIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    public function test_same_idempotency_key_records_one_return(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
        $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id, 'track_stock' => true]);
        StockBalance::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'quantity' => '10.000']);
        $purchase = Purchase::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id, 'status' => PurchaseStatus::Posted, 'posted_at' => now()]);
        $item = PurchaseItem::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $purchase->id, 'product_id' => $product->id, 'quantity' => '5.000', 'unit_cost' => '20.00', 'line_total' => '100.00']);
        $user = User::factory()->create();

        $r1 = app(ReturnPurchase::class)->handle($purchase, (int) $user->id, [['purchase_item_id' => $item->id, 'quantity' => '1.000']], 'damaged', 'KEY-1');
        $beforeReturn = PurchaseReturn::count();
        $beforeMovement = StockMovement::count();
        $beforeLedger = SupplierLedgerEntry::count();
        $r2 = app(ReturnPurchase::class)->handle($purchase, (int) $user->id, [['purchase_item_id' => $item->id, 'quantity' => '1.000']], 'damaged', 'KEY-1');
        $this->assertSame($r1->id, $r2->id);
        $this->assertSame($beforeReturn, PurchaseReturn::count());
        $this->assertSame($beforeMovement, StockMovement::count());
        $this->assertSame($beforeLedger, SupplierLedgerEntry::count());

        $r3 = app(ReturnPurchase::class)->handle($purchase, (int) $user->id, [['purchase_item_id' => $item->id, 'quantity' => '1.000']], 'damaged', 'KEY-2');
        $this->assertNotSame($r1->id, $r3->id);
    }
}
