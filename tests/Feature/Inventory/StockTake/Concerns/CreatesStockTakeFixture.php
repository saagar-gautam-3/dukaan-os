<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake\Concerns;

use App\Models\Product;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\RbacService;
use App\Tenancy\TenantContext;

trait CreatesStockTakeFixture
{
    protected function tearDownCreatesStockTakeFixture(): void
    {
        TenantContext::reset();
    }

    /** @return array{0: Shop, 1: User} */
    protected function stockTakeShopAndUser(array $attributes = []): array
    {
        $shop = Shop::factory()->create($attributes);
        TenantContext::setShop($shop);
        $user = User::factory()->create();

        return [$shop, $user];
    }

    protected function stockTakeWarehouse(Shop $shop, bool $isDefault = true): Warehouse
    {
        return TenantContext::runAs($shop, fn () => Warehouse::factory()->create([
            'shop_id' => $shop->id,
            'is_default' => $isDefault,
        ]));
    }

    protected function stockTakeProduct(Shop $shop, array $attributes = []): Product
    {
        return TenantContext::runAs($shop, fn () => Product::factory()->create(array_merge([
            'shop_id' => $shop->id,
            'track_stock' => true,
            'is_active' => true,
        ], $attributes)));
    }

    protected function stockTakeBalance(Shop $shop, Product $product, string $quantity): StockBalance
    {
        $warehouse = TenantContext::runAs($shop, fn () => Warehouse::factory()->create(['shop_id' => $shop->id]));

        return StockBalance::factory()->create([
            'shop_id' => $shop->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);
    }

    protected function stockTakeWarehouseBalance(Shop $shop, Warehouse $warehouse, Product $product, string $quantity): StockBalance
    {
        return StockBalance::factory()->create([
            'shop_id' => $shop->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);
    }

    /** @return array{0: Shop, 1: array<string, Role>, 2: array<string, User>, 3: array<string, ShopUser>} */
    protected function stockTakeShopWithRoles(): array
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $roles = app(RbacService::class)->createDefaultRolesForShop($shop);

        $memberships = [];
        $users = [];
        foreach (['Shop Owner', 'Manager', 'Accountant', 'Cashier', 'Inventory Staff'] as $roleName) {
            $user = User::factory()->create();
            $memberships[$roleName] = ShopUser::factory()->create([
                'shop_id' => $shop->id,
                'user_id' => $user->id,
                'role_id' => $roles[$roleName]->id,
                'status' => 'active',
            ]);
            $users[$roleName] = $user;
        }

        return [$shop, $roles, $users, $memberships];
    }
}
