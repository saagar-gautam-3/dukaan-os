<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use Illuminate\Support\Carbon;
use Tests\TestCase;

final class ShopDatetimeTest extends TestCase
{
    public function test_formats_in_shop_timezone_and_keeps_utc_unchanged(): void
    {
        $utc = Carbon::parse('2026-12-11 18:45:00', 'UTC');

        // Nepal time (UTC+5:45) rolls over to the next day.
        $this->assertSame('2026-12-12', format_shop_datetime($utc, 'Asia/Kathmandu', 'Y-m-d'));
        $this->assertSame('2026-12-12 00:30', format_shop_datetime($utc, 'Asia/Kathmandu'));

        // A UTC shop sees the stored value unchanged.
        $this->assertSame('2026-12-11 18:45', format_shop_datetime($utc, 'UTC'));

        // Timezone defaults to Nepal time when the shop has none.
        $this->assertSame('2026-12-12 00:30', format_shop_datetime($utc));

        $this->assertSame('', format_shop_datetime(null, 'UTC'));
    }
}
