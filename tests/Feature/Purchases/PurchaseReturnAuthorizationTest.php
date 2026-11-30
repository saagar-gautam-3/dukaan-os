<?php

declare(strict_types=1);

namespace Tests\Feature\Purchases;

use App\Enums\PurchaseStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\RbacService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseReturnAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    private function setupShopWithRoles(): array
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $roles = app(RbacService::class)->createDefaultRolesForShop($shop);
        $users = [];
        foreach (['Shop Owner', 'Manager', 'Accountant', 'Cashier', 'Inventory Staff'] as $roleName) {
            $u = User::factory()->create();
            ShopUser::factory()->create([
                'shop_id' => $shop->id,
                'user_id' => $u->id,
                'role_id' => $roles[$roleName]->id,
                'status' => 'active',
            ]);
            $users[$roleName] = $u;
        }

        return [$shop, $roles, $users];
    }

    public function test_return_routes_authorize_by_role(): void
    {
        [$shop, $roles, $users] = $this->setupShopWithRoles();
        $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
        $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id]);
        $purchase = Purchase::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id, 'status' => PurchaseStatus::Posted, 'posted_at' => now()]);
        $item = PurchaseItem::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $purchase->id, 'product_id' => $product->id]);
        $return = PurchaseReturn::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $purchase->id]);

        foreach (['Shop Owner', 'Manager', 'Accountant'] as $roleName) {
            $this->actingAs($users[$roleName])->withSession(['current_shop_id' => $shop->id])
                ->get(route('purchases.return', $purchase))->assertOk();
            $this->actingAs($users[$roleName])->withSession(['current_shop_id' => $shop->id])
                ->get(route('purchases.returns.show', [$purchase, $return]))->assertOk();
        }

        foreach (['Cashier', 'Inventory Staff'] as $roleName) {
            $this->actingAs($users[$roleName])->withSession(['current_shop_id' => $shop->id])
                ->get(route('purchases.return', $purchase))->assertForbidden();
            $this->actingAs($users[$roleName])->withSession(['current_shop_id' => $shop->id])
                ->post(route('purchases.return.store', $purchase), ['reason' => 'damaged', 'items' => [['purchase_item_id' => $item->id, 'quantity' => '1']]])->assertForbidden();
            $this->actingAs($users[$roleName])->withSession(['current_shop_id' => $shop->id])
                ->get(route('purchases.returns.show', [$purchase, $return]))->assertForbidden();
        }

        $this->get(route('purchases.return', $purchase))->assertForbidden();
    }

    public function test_cross_shop_return_routes_return_404(): void
    {
        [$shopA, $rolesA, $usersA] = $this->setupShopWithRoles();
        TenantContext::reset();
        [$shopB, $rolesB, $usersB] = $this->setupShopWithRoles();

        TenantContext::setShop($shopB);
        $warehouseB = Warehouse::factory()->create(['shop_id' => $shopB->id]);
        $supplierB = Supplier::factory()->create(['shop_id' => $shopB->id]);
        $productB = Product::factory()->create(['shop_id' => $shopB->id]);
        $purchaseB = Purchase::factory()->create(['shop_id' => $shopB->id, 'warehouse_id' => $warehouseB->id, 'supplier_id' => $supplierB->id, 'status' => PurchaseStatus::Posted, 'posted_at' => now()]);
        $itemB = PurchaseItem::factory()->create(['shop_id' => $shopB->id, 'purchase_id' => $purchaseB->id, 'product_id' => $productB->id]);
        $returnB = PurchaseReturn::factory()->create(['shop_id' => $shopB->id, 'purchase_id' => $purchaseB->id]);

        // Shop A user tries shop B resources
        $ownerA = $usersA['Shop Owner'];
        $this->actingAs($ownerA)->withSession(['current_shop_id' => $shopA->id])
            ->get(route('purchases.return', $purchaseB))->assertNotFound();
        $this->actingAs($ownerA)->withSession(['current_shop_id' => $shopA->id])
            ->get(route('purchases.returns.show', [$purchaseB, $returnB]))->assertNotFound();
    }

    public function test_wrong_purchase_for_return_returns_404(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $roles = app(RbacService::class)->createDefaultRolesForShop($shop);
        $owner = User::factory()->create();
        ShopUser::factory()->create(['shop_id' => $shop->id, 'user_id' => $owner->id, 'role_id' => $roles['Shop Owner']->id, 'status' => 'active']);

        $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
        $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id]);
        $purchase1 = Purchase::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id, 'status' => PurchaseStatus::Posted, 'posted_at' => now()]);
        $purchase2 = Purchase::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id, 'status' => PurchaseStatus::Posted, 'posted_at' => now()]);
        $return1 = PurchaseReturn::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $purchase1->id]);

        $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])
            ->get(route('purchases.returns.show', [$purchase2, $return1]))->assertNotFound();
    }

    public function test_rollout_migration_grants_permission_and_bumps_version(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $roles = app(RbacService::class)->createDefaultRolesForShop($shop);
        // remove purchases.return from all roles to simulate pre-rollout
        $perm = DB::table('permissions')->where('name', 'purchases.return')->first();
        if ($perm) {
            DB::table('role_permissions')->where('permission_id', $perm->id)->delete();
        }
        $users = [];
        foreach (['Shop Owner', 'Manager', 'Accountant', 'Cashier', 'Inventory Staff'] as $roleName) {
            $u = User::factory()->create(['permissions_version' => 1]);
            ShopUser::factory()->create(['shop_id' => $shop->id, 'user_id' => $u->id, 'role_id' => $roles[$roleName]->id, 'status' => 'active']);
            $users[$roleName] = $u;
        }
        $migration = require base_path('database/migrations/2026_11_24_000002_add_purchases_return_permission.php');
        $migration->up();
        foreach (['Shop Owner', 'Manager', 'Accountant'] as $roleName) {
            $has = DB::table('role_permissions')
                ->where('role_id', $roles[$roleName]->id)
                ->whereIn('permission_id', function ($q) {
                    $q->select('id')->from('permissions')->where('name', 'purchases.return');
                })
                ->exists();
            $this->assertTrue($has, $roleName.' should have purchases.return');
        }
        foreach (['Cashier', 'Inventory Staff'] as $roleName) {
            $has = DB::table('role_permissions')
                ->where('role_id', $roles[$roleName]->id)
                ->whereIn('permission_id', function ($q) {
                    $q->select('id')->from('permissions')->where('name', 'purchases.return');
                })
                ->exists();
            $this->assertFalse($has, $roleName.' should not have purchases.return');
        }
        foreach (['Shop Owner', 'Manager', 'Accountant'] as $roleName) {
            $this->assertGreaterThan(1, $users[$roleName]->fresh()->permissions_version);
        }
    }

    public function test_new_shop_gets_purchases_return_on_right_roles(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $roles = app(RbacService::class)->createDefaultRolesForShop($shop);
        foreach (['Shop Owner', 'Manager', 'Accountant'] as $roleName) {
            $has = DB::table('role_permissions')
                ->where('role_id', $roles[$roleName]->id)
                ->whereIn('permission_id', function ($q) {
                    $q->select('id')->from('permissions')->where('name', 'purchases.return');
                })
                ->exists();
            $this->assertTrue($has);
        }
        foreach (['Cashier', 'Inventory Staff'] as $roleName) {
            $has = DB::table('role_permissions')
                ->where('role_id', $roles[$roleName]->id)
                ->whereIn('permission_id', function ($q) {
                    $q->select('id')->from('permissions')->where('name', 'purchases.return');
                })
                ->exists();
            $this->assertFalse($has);
        }
    }

    public function test_purchase_page_shows_return_button_for_permitted_role_and_hides_for_cashier(): void
    {
        [$shop, $roles, $users] = $this->setupShopWithRoles();
        $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
        $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id]);
        $purchase = Purchase::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id, 'status' => PurchaseStatus::Posted, 'posted_at' => now()]);
        PurchaseItem::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $purchase->id, 'product_id' => $product->id]);

        $ownerResp = $this->actingAs($users['Shop Owner'])->withSession(['current_shop_id' => $shop->id])->get(route('purchases.show', $purchase));
        $ownerResp->assertOk();
        $this->assertStringContainsString(__('purchases.return_items'), $ownerResp->getContent());

        $cashierResp = $this->actingAs($users['Inventory Staff'])->withSession(['current_shop_id' => $shop->id])->get(route('purchases.show', $purchase));
        $cashierResp->assertOk();
        $this->assertStringNotContainsString(__('purchases.return_items'), $cashierResp->getContent());
    }
}
