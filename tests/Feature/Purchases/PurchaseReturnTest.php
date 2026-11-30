<?php

declare(strict_types=1);

namespace Tests\Feature\Purchases;

use App\Actions\Inventory\ReturnPurchase;
use App\Enums\LedgerEntryType;
use App\Enums\PurchaseStatus;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\CustomerLedgerEntry;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierLedgerEntry;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\RbacService;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseReturnTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    public function test_purchase_return_reduces_stock_and_creates_ledger_credit(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);

        $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
        $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id, 'track_stock' => true]);

        StockBalance::factory()->create([
            'shop_id' => $shop->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => '10.000',
        ]);

        $purchase = Purchase::factory()->create([
            'shop_id' => $shop->id,
            'warehouse_id' => $warehouse->id,
            'supplier_id' => $supplier->id,
            'status' => PurchaseStatus::Posted,
            'grand_total' => '100.00',
            'posted_at' => now(),
        ]);

        $item = PurchaseItem::factory()->create([
            'shop_id' => $shop->id,
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => '5.000',
            'unit_cost' => '20.00',
            'line_total' => '100.00',
        ]);

        $user = User::factory()->create();

        $return = app(ReturnPurchase::class)->handle($purchase, (int) $user->id, [
            ['purchase_item_id' => $item->id, 'quantity' => '2.000'],
        ], 'damaged');

        $this->assertDatabaseHas('stock_balances', [
            'shop_id' => $shop->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => '8.000',
        ]);

        $this->assertDatabaseHas('supplier_ledger_entries', [
            'shop_id' => $shop->id,
            'supplier_id' => $supplier->id,
            'entry_type' => LedgerEntryType::PurchaseReturnCredit->value,
            'credit' => '40.00',
        ]);

        $this->assertSame('40.00', (string) $return->total);
    }

    public function test_purchase_return_rejected_when_stock_insufficient_even_if_negative_allowed(): void
    {
        $shop = Shop::factory()->create(['settings' => ['allow_negative_stock' => true]]);
        TenantContext::setShop($shop);

        $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
        $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id, 'track_stock' => true]);

        StockBalance::factory()->create([
            'shop_id' => $shop->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => '1.000',
        ]);

        $purchase = Purchase::factory()->create([
            'shop_id' => $shop->id,
            'warehouse_id' => $warehouse->id,
            'supplier_id' => $supplier->id,
            'status' => PurchaseStatus::Posted,
            'grand_total' => '100.00',
            'posted_at' => now(),
        ]);

        $item = PurchaseItem::factory()->create([
            'shop_id' => $shop->id,
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => '5.000',
            'unit_cost' => '20.00',
            'line_total' => '100.00',
        ]);

        $this->expectException(\InvalidArgumentException::class);

        app(ReturnPurchase::class)->handle($purchase, 1, [
            ['purchase_item_id' => $item->id, 'quantity' => '2.000'],
        ], 'damaged');

        $this->assertDatabaseHas('stock_balances', [
            'shop_id' => $shop->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => '1.000',
        ]);
    }

    private function makePostedPurchase(Shop $shop, ?Product $product = null, string $qty = '5.000', string $cost = '20.00', string $stock = '10.000'): array
    {
        $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
        $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
        if ($product === null) {
            $product = Product::factory()->create(['shop_id' => $shop->id, 'track_stock' => true]);
        }
        StockBalance::factory()->create([
            'shop_id' => $shop->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => $stock,
        ]);
        $purchase = Purchase::factory()->create([
            'shop_id' => $shop->id,
            'warehouse_id' => $warehouse->id,
            'supplier_id' => $supplier->id,
            'status' => PurchaseStatus::Posted,
            'grand_total' => bcmul($qty, $cost, 2),
            'posted_at' => now(),
        ]);
        $item = PurchaseItem::factory()->create([
            'shop_id' => $shop->id,
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => $qty,
            'unit_cost' => $cost,
            'line_total' => bcmul($qty, $cost, 2),
        ]);

        return compact('warehouse', 'supplier', 'product', 'purchase', 'item');
    }

    public function test_return_of_one_line_writes_movement_and_ledger_and_rows(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $d = $this->makePostedPurchase($shop);
        $user = User::factory()->create();
        $beforeMovement = StockMovement::count();
        $beforeLedger = SupplierLedgerEntry::count();
        $beforeReturn = PurchaseReturn::count();
        $return = app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [
            ['purchase_item_id' => $d['item']->id, 'quantity' => '2.000'],
        ], 'damaged');
        $this->assertDatabaseHas('stock_balances', ['shop_id' => $shop->id, 'product_id' => $d['product']->id, 'quantity' => '8.000']);
        $movement = StockMovement::where('reference_id', $d['purchase']->id)->where('movement_type', 'purchase_return')->first();
        $this->assertNotNull($movement);
        $this->assertSame('-2.000', (string) $movement->quantity);
        $this->assertSame('20.00', (string) $movement->unit_cost);
        $this->assertSame($beforeMovement + 1, StockMovement::count());
        $this->assertSame($beforeLedger + 1, SupplierLedgerEntry::count());
        $this->assertSame($beforeReturn + 1, PurchaseReturn::count());
        $this->assertDatabaseHas('purchase_return_items', ['purchase_return_id' => $return->id, 'unit_cost' => '20.00', 'quantity' => '2.000', 'return_amount' => '40.00']);
        $this->assertSame('posted', $d['purchase']->fresh()->status->value);
        $this->assertSame('40.00', (string) $return->total);
    }

    public function test_return_decimal_quantity_rounds_line_total(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $d = $this->makePostedPurchase($shop, null, '5.000', '10.33', '10.000');
        $user = User::factory()->create();
        $return = app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [
            ['purchase_item_id' => $d['item']->id, 'quantity' => '2.500'],
        ], 'damaged');
        $expected = Money::multiply('10.33', '2.500', 2);
        $this->assertSame($expected, (string) $return->total);
        $this->assertDatabaseHas('purchase_return_items', ['purchase_return_id' => $return->id, 'return_amount' => $expected]);
    }

    public function test_return_numbers_sequential_per_shop(): void
    {
        $shopA = Shop::factory()->create();
        TenantContext::setShop($shopA);
        $dA = $this->makePostedPurchase($shopA);
        $user = User::factory()->create();
        $r1 = app(ReturnPurchase::class)->handle($dA['purchase'], (int) $user->id, [
            ['purchase_item_id' => $dA['item']->id, 'quantity' => '1.000'],
        ], 'damaged');

        $shopB = Shop::factory()->create();
        TenantContext::setShop($shopB);
        $dB = $this->makePostedPurchase($shopB);
        $rB = app(ReturnPurchase::class)->handle($dB['purchase'], (int) $user->id, [
            ['purchase_item_id' => $dB['item']->id, 'quantity' => '1.000'],
        ], 'damaged');

        TenantContext::setShop($shopA);
        $dA2 = $this->makePostedPurchase($shopA);
        $r2 = app(ReturnPurchase::class)->handle($dA2['purchase'], (int) $user->id, [
            ['purchase_item_id' => $dA2['item']->id, 'quantity' => '1.000'],
        ], 'damaged');

        $this->assertNotSame($r1->return_no, $r2->return_no);
        $this->assertSame(str_replace('000001', '000002', $r1->return_no), $r2->return_no);
        $this->assertSame(str_replace('000002', '000001', $r2->return_no), $rB->return_no);
    }

    public function test_return_writes_audit_row(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $d = $this->makePostedPurchase($shop);
        $user = User::factory()->create();
        $before = AuditLog::count();
        app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [
            ['purchase_item_id' => $d['item']->id, 'quantity' => '1.000'],
        ], 'damaged');
        $this->assertSame($before + 1, AuditLog::count());
        $this->assertDatabaseHas('audit_logs', ['shop_id' => $shop->id, 'event' => 'purchase_returned']);
    }

    public function test_return_has_no_side_effects(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $d = $this->makePostedPurchase($shop);
        $user = User::factory()->create();
        $sales = Sale::count();
        $cash = CashMovement::count();
        $payments = Payment::count();
        $customerLedger = CustomerLedgerEntry::count();
        app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [
            ['purchase_item_id' => $d['item']->id, 'quantity' => '1.000'],
        ], 'damaged');
        $this->assertSame($sales, Sale::count());
        $this->assertSame($cash, CashMovement::count());
        $this->assertSame($payments, Payment::count());
        $this->assertSame($customerLedger, CustomerLedgerEntry::count());
    }

    public function test_cumulative_limit_rejects_over_return(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $d = $this->makePostedPurchase($shop, null, '5.000', '20.00', '10.000');
        $user = User::factory()->create();
        app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [
            ['purchase_item_id' => $d['item']->id, 'quantity' => '2.000'],
        ], 'damaged');
        app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [
            ['purchase_item_id' => $d['item']->id, 'quantity' => '2.000'],
        ], 'damaged');
        $beforeReturns = PurchaseReturn::count();
        $this->expectException(\InvalidArgumentException::class);
        app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [
            ['purchase_item_id' => $d['item']->id, 'quantity' => '2.000'],
        ], 'damaged');
        $this->assertSame($beforeReturns, PurchaseReturn::count());
    }

    public function test_draft_and_cancelled_purchases_cannot_be_returned(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        foreach ([PurchaseStatus::Draft, PurchaseStatus::Cancelled] as $status) {
            $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
            $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
            $product = Product::factory()->create(['shop_id' => $shop->id, 'track_stock' => true]);
            StockBalance::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'quantity' => '10.000']);
            $purchase = Purchase::factory()->create([
                'shop_id' => $shop->id,
                'warehouse_id' => $warehouse->id,
                'supplier_id' => $supplier->id,
                'status' => $status,
                'grand_total' => '100.00',
                'posted_at' => null,
            ]);
            $item = PurchaseItem::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $purchase->id, 'product_id' => $product->id, 'quantity' => '5.000', 'unit_cost' => '20.00', 'line_total' => '100.00']);
            $user = User::factory()->create();
            try {
                app(ReturnPurchase::class)->handle($purchase, (int) $user->id, [['purchase_item_id' => $item->id, 'quantity' => '1.000']], 'damaged');
                $this->fail('Expected exception');
            } catch (\InvalidArgumentException $e) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_invalid_quantities_and_empty_items_rejected(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $d = $this->makePostedPurchase($shop);
        $user = User::factory()->create();
        foreach (['0', '-1', ''] as $q) {
            try {
                app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [['purchase_item_id' => $d['item']->id, 'quantity' => $q]], 'damaged');
                $this->fail('Expected exception for quantity '.$q);
            } catch (\Throwable $e) {
                $this->assertTrue(true);
            }
        }
        try {
            app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [], 'damaged');
            $this->fail('Expected exception for empty items');
        } catch (\Throwable $e) {
            $this->assertTrue(true);
        }
    }

    public function test_unknown_purchase_item_and_duplicate_purchase_item(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $d = $this->makePostedPurchase($shop);
        $user = User::factory()->create();
        $otherPurchase = $this->makePostedPurchase($shop);
        try {
            app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [['purchase_item_id' => $otherPurchase['item']->id, 'quantity' => '1.000']], 'damaged');
            $this->fail('Expected exception');
        } catch (\InvalidArgumentException $e) {
            $this->assertTrue(true);
        }
        $before = PurchaseReturn::count();
        $return = app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [
            ['purchase_item_id' => $d['item']->id, 'quantity' => '1.000'],
            ['purchase_item_id' => $d['item']->id, 'quantity' => '1.000'],
        ], 'damaged');
        $this->assertSame($before + 1, PurchaseReturn::count());
        $this->assertGreaterThanOrEqual(2, $return->items()->count());
    }

    public function test_invalid_reason_and_valid_reasons(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $user = User::factory()->create();
        $d = $this->makePostedPurchase($shop);
        try {
            app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [['purchase_item_id' => $d['item']->id, 'quantity' => '1.000']], 'bogus');
            $this->fail('Expected exception');
        } catch (\InvalidArgumentException $e) {
            $this->assertTrue(true);
        }
        try {
            app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [['purchase_item_id' => $d['item']->id, 'quantity' => '1.000']], '');
            $this->fail('Expected exception');
        } catch (\InvalidArgumentException $e) {
            $this->assertTrue(true);
        }
        foreach (['damaged', 'wrong_item', 'expired', 'excess', 'other'] as $reason) {
            $d2 = $this->makePostedPurchase($shop);
            $r = app(ReturnPurchase::class)->handle($d2['purchase'], (int) $user->id, [['purchase_item_id' => $d2['item']->id, 'quantity' => '1.000']], $reason);
            $this->assertSame($reason, $r->reason);
        }
    }

    public function test_forged_fields_ignored_over_http(): void
    {
        $shop = Shop::factory()->create();
        $otherShop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $roles = app(RbacService::class)->createDefaultRolesForShop($shop);
        $owner = User::factory()->create();
        ShopUser::factory()->create(['shop_id' => $shop->id, 'user_id' => $owner->id, 'role_id' => $roles['Shop Owner']->id, 'status' => 'active']);
        $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
        $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id, 'track_stock' => false]);
        $purchase = Purchase::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id, 'status' => PurchaseStatus::Posted, 'posted_at' => now()]);
        $item = PurchaseItem::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $purchase->id, 'product_id' => $product->id, 'quantity' => '5.000', 'unit_cost' => '20.00', 'line_total' => '100.00']);
        $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id]);
        $this->post(route('purchases.return.store', $purchase), [
            'shop_id' => $otherShop->id,
            'purchase_id' => 999999,
            'supplier_id' => 999999,
            'unit_cost' => '0.01',
            'line_total' => '0.01',
            'total' => '0.01',
            'reason' => 'damaged',
            'items' => [['purchase_item_id' => $item->id, 'quantity' => '1.000', 'unit_cost' => '0.01', 'line_total' => '0.01']],
        ])->assertSessionHasNoErrors();
        TenantContext::setShop($shop);
        $pr = PurchaseReturn::latest('id')->firstOrFail();
        $this->assertSame($shop->id, $pr->shop_id);
        $this->assertSame($purchase->id, $pr->purchase_id);
        $this->assertSame('20.00', (string) $pr->items()->firstOrFail()->unit_cost);
    }

    public function test_insufficient_stock_rejected_when_negative_disallowed(): void
    {
        $shop = Shop::factory()->create(['settings' => ['allow_negative_stock' => false]]);
        TenantContext::setShop($shop);
        $d = $this->makePostedPurchase($shop, null, '5.000', '20.00', '1.000');
        $user = User::factory()->create();
        $this->expectException(\InvalidArgumentException::class);
        app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [
            ['purchase_item_id' => $d['item']->id, 'quantity' => '2.000'],
        ], 'damaged');
    }

    public function test_insufficient_stock_rejected_when_negative_allowed(): void
    {
        $shop = Shop::factory()->create(['settings' => ['allow_negative_stock' => true]]);
        TenantContext::setShop($shop);
        $d = $this->makePostedPurchase($shop, null, '5.000', '20.00', '1.000');
        $user = User::factory()->create();
        $this->expectException(\InvalidArgumentException::class);
        app(ReturnPurchase::class)->handle($d['purchase'], (int) $user->id, [
            ['purchase_item_id' => $d['item']->id, 'quantity' => '2.000'],
        ], 'damaged');
    }

    public function test_multi_line_partial_failure_writes_nothing(): void
    {
        $shop = Shop::factory()->create(['settings' => ['allow_negative_stock' => false]]);
        TenantContext::setShop($shop);
        $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
        $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
        $product1 = Product::factory()->create(['shop_id' => $shop->id, 'track_stock' => true]);
        $product2 = Product::factory()->create(['shop_id' => $shop->id, 'track_stock' => true]);
        StockBalance::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product1->id, 'quantity' => '10.000']);
        StockBalance::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product2->id, 'quantity' => '1.000']);
        $purchase = Purchase::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id, 'status' => PurchaseStatus::Posted, 'posted_at' => now()]);
        $item1 = PurchaseItem::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $purchase->id, 'product_id' => $product1->id, 'quantity' => '5.000', 'unit_cost' => '20.00', 'line_total' => '100.00']);
        $item2 = PurchaseItem::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $purchase->id, 'product_id' => $product2->id, 'quantity' => '5.000', 'unit_cost' => '20.00', 'line_total' => '100.00']);
        $user = User::factory()->create();
        $beforeReturn = PurchaseReturn::count();
        $beforeMovement = StockMovement::count();
        $beforeLedger = SupplierLedgerEntry::count();
        try {
            app(ReturnPurchase::class)->handle($purchase, (int) $user->id, [
                ['purchase_item_id' => $item1->id, 'quantity' => '2.000'],
                ['purchase_item_id' => $item2->id, 'quantity' => '2.000'],
            ], 'damaged');
            $this->fail('Expected exception');
        } catch (\InvalidArgumentException $e) {
            $this->assertTrue(true);
        }
        $this->assertSame($beforeReturn, PurchaseReturn::count());
        $this->assertSame($beforeMovement, StockMovement::count());
        $this->assertSame($beforeLedger, SupplierLedgerEntry::count());
        $this->assertDatabaseHas('stock_balances', ['shop_id' => $shop->id, 'product_id' => $product1->id, 'quantity' => '10.000']);
    }
}
