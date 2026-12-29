<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use App\Support\PlatformAuditEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/admin/login');

        $response->assertOk();
        $response->assertSee('noindex,nofollow,noarchive', false);
        $response->assertSee(route('admin.login.store'), false);
    }

    public function test_platform_admin_logs_in_via_admin_login_and_is_sent_to_platform_area(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => bcrypt('password123'),
            'is_platform_admin' => true,
        ]);

        $response = $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'password123',
        ]);

        $this->assertAuthenticatedAs($admin);
        $response->assertRedirect(route('platform.shops.index'));
        $this->assertNull(session('current_shop_id'));

        $this->get(route('platform.shops.index'))
            ->assertRedirect(route('platform.2fa.setup'));
    }

    public function test_shop_owner_cannot_log_in_via_admin_login_and_sees_generic_failed_message(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'email' => 'owner@example.com',
            'password' => bcrypt('password123'),
            'is_platform_admin' => false,
        ]);
        ShopUser::factory()->create([
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'status' => 'active',
        ]);

        $response = $this->from('/admin/login')->post('/admin/login', [
            'email' => 'owner@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect('/admin/login');
        $response->assertSessionHasErrors([
            'email' => trans('auth.failed'),
        ]);
        $this->assertGuest();
        $this->assertNull(session('current_shop_id'));
    }

    public function test_platform_admin_without_membership_cannot_use_shop_login(): void
    {
        $admin = User::factory()->create([
            'email' => 'platform-only@example.com',
            'password' => bcrypt('password123'),
            'is_platform_admin' => true,
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'platform-only@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors([
            'email' => trans('auth.failed'),
        ]);
        $this->assertGuest();
    }

    public function test_platform_admin_with_active_membership_can_still_use_shop_login(): void
    {
        $shop = Shop::factory()->create();
        $admin = User::factory()->create([
            'email' => 'hybrid-admin@example.com',
            'password' => bcrypt('password123'),
            'is_platform_admin' => true,
        ]);
        ShopUser::factory()->create([
            'shop_id' => $shop->id,
            'user_id' => $admin->id,
            'status' => 'active',
        ]);

        $response = $this->post('/login', [
            'email' => 'hybrid-admin@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->assertSame($shop->id, session('current_shop_id'));
    }

    public function test_admin_login_is_throttled_after_five_failed_attempts(): void
    {
        $admin = User::factory()->create([
            'email' => 'throttle-admin@example.com',
            'password' => bcrypt('correct-password'),
            'is_platform_admin' => true,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', [
                'email' => $admin->email,
                'password' => 'wrong-password',
            ]);
        }

        $response = $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(429);
        $this->assertGuest();
    }

    public function test_guest_on_platform_route_is_redirected_to_admin_login(): void
    {
        $this->get('/platform/shops')->assertRedirect(route('admin.login'));
    }

    public function test_admin_login_does_not_set_current_shop_id(): void
    {
        $shop = Shop::factory()->create();
        $admin = User::factory()->create([
            'email' => 'no-shop-session@example.com',
            'password' => bcrypt('password123'),
            'is_platform_admin' => true,
        ]);
        ShopUser::factory()->create([
            'shop_id' => $shop->id,
            'user_id' => $admin->id,
            'status' => 'active',
        ]);

        $this->post('/admin/login', [
            'email' => 'no-shop-session@example.com',
            'password' => 'password123',
        ]);

        $this->assertAuthenticatedAs($admin);
        $this->assertFalse(session()->has('current_shop_id'));
    }

    public function test_create_admin_command_rejects_short_password_and_records_audit_event(): void
    {
        $this->artisan('platform:create-admin')
            ->expectsQuestion('Name', 'Platform Admin')
            ->expectsQuestion('Email', 'new-admin@example.com')
            ->expectsQuestion('Password (min 12 characters)', 'short-pass')
            ->expectsOutput('Password must be at least 12 characters.')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'new-admin@example.com']);
        $this->assertDatabaseCount('audit_logs', 0);

        $this->artisan('platform:create-admin')
            ->expectsQuestion('Name', 'Platform Admin')
            ->expectsQuestion('Email', 'new-admin@example.com')
            ->expectsQuestion('Password (min 12 characters)', 'long-enough-password')
            ->expectsOutput('Platform admin created: new-admin@example.com')
            ->assertExitCode(0);

        $user = User::query()->where('email', 'new-admin@example.com')->firstOrFail();
        $this->assertTrue($user->isPlatformAdmin());
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('long-enough-password', $user->password));

        $this->assertDatabaseHas('audit_logs', [
            'event' => PlatformAuditEvents::ADMIN_CREATED,
            'auditable_type' => $user->getMorphClass(),
            'auditable_id' => $user->id,
            'user_id' => null,
        ]);

        $log = AuditLog::query()->where('event', PlatformAuditEvents::ADMIN_CREATED)->firstOrFail();
        $this->assertSame([], $log->old_values);
        $this->assertSame('new-admin@example.com', $log->new_values['email'] ?? null);
    }
}
