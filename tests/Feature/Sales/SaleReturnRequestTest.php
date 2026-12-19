<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\Sale;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use App\Services\RbacService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SaleReturnRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_return_reason_is_rejected(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $roles = app(RbacService::class)->createDefaultRolesForShop($shop);
        $user = User::factory()->create();
        ShopUser::factory()->create([
            'shop_id' => $shop->id,
            'user_id' => $user->id,
            'role_id' => $roles['Shop Owner']->id,
            'status' => 'active',
        ]);
        $sale = Sale::factory()->posted()->create(['shop_id' => $shop->id]);

        $this->actingAs($user)
            ->withSession(['current_shop_id' => $shop->id])
            ->post(route('sales.return.store', $sale), [
                'reason' => '',
                'items' => [],
            ])
            ->assertSessionHasErrors('reason');

        TenantContext::reset();
    }
}
