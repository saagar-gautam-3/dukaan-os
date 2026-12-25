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
            'dashboard',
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

                if ($this->hasVisibleTextAtEveryBreakpoint($inner)) {
                    continue;
                }

                $this->fail(
                    'Icon-only control without aria-label on '.$name.': '.preg_replace('~\s+~', ' ', $control[0])
                );
            }

            $this->assertGreaterThan(0, $checked, 'No <a>/<button> controls were inspected on '.$name);
        }
    }

    public function test_responsive_hidden_text_is_detected(): void
    {
        $this->assertFalse($this->hasVisibleTextAtEveryBreakpoint(
            '<i class="bi bi-gear"></i><span class="d-none d-sm-inline">Settings</span>'
        ));
        $this->assertFalse($this->hasVisibleTextAtEveryBreakpoint(
            '<i class="bi bi-gear"></i><span class="d-sm-none">Settings</span>'
        ));
        $this->assertTrue($this->hasVisibleTextAtEveryBreakpoint(
            '<i class="bi bi-gear"></i><span>Settings</span>'
        ));
        $this->assertTrue($this->hasVisibleTextAtEveryBreakpoint(
            '<span class="d-none d-sm-inline">Settings</span><span class="d-sm-none">Settings</span>'
        ));
    }

    private function hasVisibleTextAtEveryBreakpoint(string $html): bool
    {
        $document = new \DOMDocument;
        $document->loadHTML(
            '<!doctype html><html><head><meta charset="utf-8"></head><body><div>'.$html.'</div></body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING
        );
        $xpath = new \DOMXPath($document);
        $breakpoints = ['' => 0, 'sm' => 1, 'md' => 2, 'lg' => 3, 'xl' => 4, 'xxl' => 5];

        foreach (array_values($breakpoints) as $viewport) {
            $found = false;
            foreach ($xpath->query('//body//text()') as $text) {
                if (trim($text->textContent) === '') {
                    continue;
                }

                $visible = true;
                for ($element = $text->parentNode; $element instanceof \DOMElement; $element = $element->parentNode) {
                    if ($element->hasAttribute('hidden') || $element->getAttribute('aria-hidden') === 'true') {
                        $visible = false;
                        break;
                    }

                    $display = 'inline';
                    $priority = -1;
                    foreach (preg_split('/\s+/', $element->getAttribute('class')) ?: [] as $class) {
                        if (preg_match('/^d-(?:(sm|md|lg|xl|xxl)-)?(none|inline|inline-block|block|flex|inline-flex|grid|inline-grid|table|table-row|table-cell)$/', $class, $match) !== 1) {
                            continue;
                        }
                        $level = $breakpoints[$match[1] ?? ''];
                        if ($level <= $viewport && $level > $priority) {
                            $priority = $level;
                            $display = $match[2];
                        }
                    }
                    if ($display === 'none') {
                        $visible = false;
                        break;
                    }
                }
                if ($visible) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                return false;
            }
        }

        return true;
    }
}
