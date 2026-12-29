<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('Dukaan OS');
    }

    public function test_users_can_authenticate_and_single_shop_is_selected_in_session(): void
    {
        $user = User::factory()->create([
            'email' => 'loginuser@example.com',
            'password' => bcrypt('password123'),
        ]);

        $shop = Shop::factory()->create();

        ShopUser::factory()->create([
            'shop_id' => $shop->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $response = $this->post('/login', [
            'email' => 'loginuser@example.com',
            'password' => 'password123',
        ]);

        $this->assertAuthenticated();
        $this->assertEquals($shop->id, session('current_shop_id'));
        $response->assertRedirect(route('dashboard'));
    }

    public function test_users_with_multiple_shops_redirect_to_shop_picker(): void
    {
        $user = User::factory()->create([
            'email' => 'multiuser@example.com',
            'password' => bcrypt('password123'),
        ]);

        $shop1 = Shop::factory()->create();
        $shop2 = Shop::factory()->create();

        ShopUser::factory()->create([
            'shop_id' => $shop1->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        ShopUser::factory()->create([
            'shop_id' => $shop2->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $response = $this->post('/login', [
            'email' => 'multiuser@example.com',
            'password' => 'password123',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('shops.picker'));
    }

    public function test_platform_admin_without_shops_is_rejected_from_shop_login(): void
    {
        $admin = User::factory()->create([
            'email' => 'platform-empty@example.com',
            'password' => bcrypt('password123'),
            'email_verified_at' => now(),
            'is_platform_admin' => true,
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors([
            'email' => trans('auth.failed'),
        ]);
        $this->assertGuest();
        $this->assertNull(session('current_shop_id'));
    }

    public function test_platform_admin_with_shop_keeps_shop_login_flow(): void
    {
        $admin = User::factory()->create([
            'email' => 'platform-shop@example.com',
            'password' => bcrypt('password123'),
            'email_verified_at' => now(),
            'is_platform_admin' => true,
        ]);
        $shop = Shop::factory()->create();
        ShopUser::factory()->create([
            'shop_id' => $shop->id,
            'user_id' => $admin->id,
            'status' => 'active',
        ]);

        $response = $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->assertSame($shop->id, session('current_shop_id'));
        $this->get('/shops/picker')
            ->assertOk()
            ->assertSee(route('platform.shops.index'))
            ->assertSee(__('common.platform_shops'));
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee(route('platform.shops.index'))
            ->assertSee(__('common.platform_shops'));
    }

    public function test_normal_shop_owner_login_keeps_tenant_dashboard_flow(): void
    {
        $owner = User::factory()->create([
            'email' => 'normal-owner@example.com',
            'password' => bcrypt('password123'),
            'email_verified_at' => now(),
            'is_platform_admin' => false,
        ]);
        $shop = Shop::factory()->create();
        ShopUser::factory()->create([
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'status' => 'active',
        ]);

        $response = $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->get('/platform/shops')->assertForbidden();
    }

    public function test_users_cannot_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create([
            'email' => 'testuser@example.com',
            'password' => bcrypt('correct-password'),
        ]);

        $this->post('/login', [
            'email' => 'testuser@example.com',
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_login_throttling_after_five_failed_attempts(): void
    {
        $user = User::factory()->create([
            'email' => 'throttleuser@example.com',
            'password' => bcrypt('correct-password'),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => 'throttleuser@example.com',
                'password' => 'wrong-password',
            ]);
        }

        // 6th attempt should be throttled
        $response = $this->post('/login', [
            'email' => 'throttleuser@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(429);
        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
