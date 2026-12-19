<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Models\Shop;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class FormatShopDatetimeTest extends TestCase
{
    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    public function test_explicit_timezone_always_wins(): void
    {
        $shop = new Shop(['timezone' => 'UTC']);
        $shop->id = 42;
        TenantContext::setShop($shop);
        $date = Carbon::parse('2026-12-11 18:45:00', 'UTC');

        $this->assertSame('2026-12-12 00:30', format_shop_datetime($date, 'Asia/Kathmandu'));
    }

    public function test_null_timezone_uses_current_shop_timezone(): void
    {
        $shop = new Shop(['timezone' => 'Asia/Kathmandu']);
        $shop->id = 43;
        TenantContext::setShop($shop);
        $date = Carbon::parse('2026-12-11 18:45:00', 'UTC');

        $this->assertSame('2026-12-12 00:30', format_shop_datetime($date, null));
    }

    public function test_no_tenant_context_uses_original_kathmandu_default(): void
    {
        config(['app.timezone' => 'UTC']);
        TenantContext::reset();
        $date = Carbon::parse('2026-12-11 18:45:00', 'UTC');

        $this->assertSame('2026-12-12 00:30', format_shop_datetime($date, null));
    }
}
