<?php

declare(strict_types=1);

namespace Tests\Feature\Purchases;

use App\Actions\Inventory\ReturnPurchase;
use App\Enums\LedgerEntryType;
use App\Enums\PurchaseStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Shop;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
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
}
