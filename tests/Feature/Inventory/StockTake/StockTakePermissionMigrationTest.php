<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Services\RbacService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

class StockTakePermissionMigrationTest extends TestCase
{
    use CreatesStockTakeFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownCreatesStockTakeFixture();
        parent::tearDown();
    }

    public function test_permission_is_declared_in_system_catalogue(): void
    {
        $this->assertArrayHasKey('stock.take', RbacService::PERMISSIONS);
    }

    public function test_new_shops_receive_stock_take_on_owner_manager_and_inventory_staff_only(): void
    {
        [$shop, $roles] = $this->stockTakeShopWithRoles();

        foreach (['Shop Owner', 'Manager', 'Inventory Staff'] as $roleName) {
            $this->assertTrue($roles[$roleName]->hasPermission('stock.take'), $roleName.' should have stock.take');
        }
        foreach (['Accountant', 'Cashier'] as $roleName) {
            $this->assertFalse($roles[$roleName]->hasPermission('stock.take'), $roleName.' should not have stock.take');
        }
    }

    public function test_rollout_migration_is_idempotent(): void
    {
        [$shop, $roles, $users] = $this->stockTakeShopWithRoles();

        $permissionId = DB::table('permissions')->where('name', 'stock.take')->value('id');
        DB::table('role_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('id', $permissionId)->delete();

        foreach (['Shop Owner', 'Manager', 'Inventory Staff', 'Accountant', 'Cashier'] as $roleName) {
            $this->assertFalse($roles[$roleName]->fresh()->hasPermission('stock.take'));
        }

        $versionBefore = (int) $users['Shop Owner']->fresh()->permissions_version;
        $migration = require database_path('migrations/2026_11_30_000002_add_stock_take_permission.php');
        $migration->up();
        $migration->up();

        foreach (['Shop Owner', 'Manager', 'Inventory Staff'] as $roleName) {
            $this->assertTrue($roles[$roleName]->fresh()->hasPermission('stock.take'));
        }
        foreach (['Accountant', 'Cashier'] as $roleName) {
            $this->assertFalse($roles[$roleName]->fresh()->hasPermission('stock.take'));
        }
        $this->assertSame(1, DB::table('permissions')->where('name', 'stock.take')->count());
        $this->assertSame($versionBefore + 2, (int) $users['Shop Owner']->fresh()->permissions_version);
    }
}
