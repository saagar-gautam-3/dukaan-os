<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Actions\Inventory\StartStockTake;
use App\Enums\StockTakeStatus;
use App\Models\StockTake;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

class StockTakeAuthorizationTest extends TestCase
{
    use CreatesStockTakeFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownCreatesStockTakeFixture();
        parent::tearDown();
    }

    public function test_policy_allows_only_permitted_roles(): void
    {
        [$shop, $roles, $users, $memberships] = $this->stockTakeShopWithRoles();
        $this->stockTakeProduct($shop);
        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        $take->status = StockTakeStatus::Counting;
        $take->save();

        foreach (['Shop Owner', 'Manager', 'Inventory Staff'] as $roleName) {
            TenantContext::setShop($shop, $memberships[$roleName]);
            $this->actingAs($users[$roleName]);
            $this->assertTrue(Gate::allows('view', $take), $roleName.' should view');
            $this->assertTrue(Gate::allows('create', StockTake::class), $roleName.' should create');
            $this->assertTrue(Gate::allows('record', $take), $roleName.' should record');
            $this->assertTrue(Gate::allows('cancel', $take), $roleName.' should cancel');
            $this->assertTrue(Gate::allows('complete', $take), $roleName.' should complete');
        }

        foreach (['Accountant', 'Cashier'] as $roleName) {
            TenantContext::setShop($shop, $memberships[$roleName]);
            $this->actingAs($users[$roleName]);
            $this->assertFalse(Gate::allows('view', $take), $roleName.' should not view');
            $this->assertFalse(Gate::allows('create', StockTake::class), $roleName.' should not create');
            $this->assertFalse(Gate::allows('record', $take), $roleName.' should not record');
            $this->assertFalse(Gate::allows('cancel', $take), $roleName.' should not cancel');
            $this->assertFalse(Gate::allows('complete', $take), $roleName.' should not complete');
        }
    }

    public function test_policy_denies_foreign_shop_take(): void
    {
        [$shopA, $rolesA, $usersA, $membershipsA] = $this->stockTakeShopWithRoles();
        $this->stockTakeProduct($shopA);
        $takeA = app(StartStockTake::class)->execute($shopA, $usersA['Shop Owner'], []);

        TenantContext::reset();
        [$shopB, $rolesB, $usersB, $membershipsB] = $this->stockTakeShopWithRoles();
        TenantContext::setShop($shopB, $membershipsB['Shop Owner']);
        $this->actingAs($usersB['Shop Owner']);

        $this->assertFalse(Gate::allows('view', $takeA));
        $this->assertFalse(Gate::allows('record', $takeA));
        $this->assertFalse(Gate::allows('complete', $takeA));
    }
}
