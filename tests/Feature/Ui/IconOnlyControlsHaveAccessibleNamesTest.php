<?php

declare(strict_types=1);

namespace Tests\Feature\Ui;

use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use App\Services\RbacService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class IconOnlyControlsHaveAccessibleNamesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    public function test_icon_only_controls_have_aria_labels_on_owner_pages(): void
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);

        $roles = app(RbacService::class)->createDefaultRolesForShop($shop);
        $owner = User::factory()->create();
        ShopUser::create([
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'role_id' => $roles['Shop Owner']->id,
            'status' => 'active',
        ]);

        $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id]);

        $routes = [
            'sales.index',
            'products.index',
            'customers.index',
            'suppliers.index',
            'expenses.index',
            'purchases.index',
            'cash.index',
            'pos',
        ];

        foreach ($routes as $name) {
            $html = (string) $this->get(route($name))->assertOk()->getContent();
            $html = preg_replace('/<!--.*?-->/s', ' ', $html) ?? $html;
            $html = preg_replace('/<script\b[^>]*>.*?<\/script\s*>/is', ' ', $html) ?? $html;
            $html = preg_replace('/<style\b[^>]*>.*?<\/style\s*>/is', ' ', $html) ?? $html;

            preg_match_all('~<(a|button)\b([^>]*)>(.*?)</\1\s*>~is', $html, $controls, PREG_SET_ORDER);
            $checked = 0;

            foreach ($controls as $control) {
                $checked++;
                $attributes = $control[2];
                $inner = $control[3];

                if (preg_match('~aria-label=|aria-labelledby=|visually-hidden|sr-only~i', $attributes.' '.$inner) === 1) {
                    continue;
                }

                if (preg_match('~<i\b[^>]*\bbi-~i', $inner) !== 1) {
                    continue;
                }

                $visible = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($visible !== '') {
                    continue;
                }

                $this->fail(
                    'Icon-only control without aria-label on '.$name.': '.preg_replace('~\s+~', ' ', $control[0])
                );
            }

            $this->assertGreaterThan(0, $checked, 'No <a>/<button> controls were inspected on '.$name);
        }
    }
}
