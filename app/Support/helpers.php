<?php

declare(strict_types=1);

use App\Support\BikramSambat;
use App\Support\FiscalYear;
use App\Support\NepaliNumber;
use App\Support\NepaliPhone;
use App\Support\RoutePermissionMap;
use App\Tenancy\TenantContext;
use Carbon\CarbonInterface;

if (! function_exists('format_npr')) {
    function format_npr(int|string|null $amount, ?string $locale = null, bool $withSymbol = true): string
    {
        return NepaliNumber::formatNpr($amount, $locale, $withSymbol);
    }
}

if (! function_exists('to_devanagari')) {
    function to_devanagari(string|int $value): string
    {
        return NepaliNumber::toDevanagari($value);
    }
}

if (! function_exists('to_ascii_digits')) {
    function to_ascii_digits(string $value): string
    {
        return NepaliNumber::toAscii($value);
    }
}

if (! function_exists('bs_date')) {
    function bs_date(CarbonInterface|string|null $date = null, ?string $locale = null, bool $withAd = false): string
    {
        return BikramSambat::formatBs($date, $locale, $withAd);
    }
}

if (! function_exists('format_shop_datetime')) {
    /**
     * Format a stored UTC timestamp in the shop's local timezone.
     */
    function format_shop_datetime(?CarbonInterface $date, ?string $shopTimezone = null, string $format = 'Y-m-d H:i'): string
    {
        if ($date === null) {
            return '';
        }

        if ($shopTimezone === null || $shopTimezone === '') {
            $shop = TenantContext::getShop();
            if ($shop === null) {
                $shopTimezone = 'Asia/Kathmandu';
            } else {
                $request = request();
                $shopTimezones = $request->attributes->get('format_shop_datetime.timezones', []);
                $shopTimezones[$shop->id] ??= $shop->timezone;
                $request->attributes->set('format_shop_datetime.timezones', $shopTimezones);
                $shopTimezone = $shopTimezones[$shop->id];
            }
        }

        return $date->copy()->timezone($shopTimezone)->format($format);
    }
}

if (! function_exists('nepali_phone')) {
    function nepali_phone(?string $phone): ?string
    {
        return NepaliPhone::normalize($phone);
    }
}

if (! function_exists('nepal_fiscal_year')) {
    function nepal_fiscal_year(CarbonInterface|string|null $date = null): string
    {
        return FiscalYear::forDate($date);
    }
}

if (! function_exists('can_route')) {
    /**
     * Whether the current user may use the named route (mirrors controller authorization).
     */
    function can_route(string $routeName, mixed $model = null): bool
    {
        return RoutePermissionMap::allows($routeName, $model);
    }
}

if (! function_exists('can_switch_shop')) {
    /**
     * Show shop switching UI only when the user belongs to more than one active shop.
     */
    function can_switch_shop(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        // Mirror QueryActiveMemberships: only active memberships of active shops count.
        return $user->activeShopUsers()
            ->whereHas('shop', fn ($query) => $query->where('is_active', true))
            ->count() > 1;
    }
}

if (! function_exists('format_quantity')) {
    function format_quantity(int|string|null $quantity, bool|int $isFractional = false, ?string $locale = null): string
    {
        return NepaliNumber::formatQuantity($quantity, $isFractional, $locale);
    }
}
