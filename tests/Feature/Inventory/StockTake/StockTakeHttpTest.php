<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Actions\Inventory\CancelStockTake;
use App\Actions\Inventory\StartStockTake;
use App\Enums\StockTakeStatus;
use App\Models\Category;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

final class StockTakeHttpTest extends TestCase
{
    use CreatesStockTakeFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownCreatesStockTakeFixture();
        parent::tearDown();
    }

    private function ownerContext(): array
    {
        [$shop, $roles, $users, $memberships] = $this->stockTakeShopWithRoles();
        TenantContext::setShop($shop, $memberships['Shop Owner']);
        $this->actingAs($users['Shop Owner'])->withSession(['current_shop_id' => $shop->id]);

        return [$shop, $users, $memberships];
    }

    public function test_index_requires_permission(): void
    {
        [$shop, $roles, $users, $memberships] = $this->stockTakeShopWithRoles();
        $noPermUser = User::factory()->create();
        ShopUser::factory()->create([
            'shop_id' => $shop->id,
            'user_id' => $noPermUser->id,
            'role_id' => Role::factory()->create(['shop_id' => $shop->id, 'name' => 'NoPerms'])->id,
            'status' => 'active',
        ]);
        TenantContext::setShop($shop);
        $this->actingAs($noPermUser)->withSession(['current_shop_id' => $shop->id])
            ->get(route('stock-takes.index'))
            ->assertForbidden();
    }

    public function test_guest_redirected(): void
    {
        $this->get(route('stock-takes.index'))->assertRedirect(route('login'));
    }

    public function test_tenant_404_for_foreign_take(): void
    {
        [$shopA] = $this->stockTakeShopAndUser();
        $productA = $this->stockTakeProduct($shopA);
        $userA = User::factory()->create();
        TenantContext::runAs($shopA, function () use ($shopA, $userA) {
            ShopUser::factory()->create(['shop_id' => $shopA->id, 'user_id' => $userA->id, 'status' => 'active']);
        });
        $takeA = app(StartStockTake::class)->execute($shopA, $userA, []);

        TenantContext::reset();
        [$shopB, $rolesB, $usersB, $membershipsB] = $this->stockTakeShopWithRoles();
        TenantContext::setShop($shopB, $membershipsB['Shop Owner']);
        $this->actingAs($usersB['Shop Owner'])->withSession(['current_shop_id' => $shopB->id])
            ->get(route('stock-takes.show', $takeA))
            ->assertNotFound();
    }

    public function test_start_via_http_success_and_second_blocked(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();

        $response = $this->post(route('stock-takes.store'), []);
        $response->assertRedirect();
        $this->assertStringContainsString('/stock-takes/', $response->headers->get('Location'));

        // second open take blocked
        $response2 = $this->post(route('stock-takes.store'), []);
        $response2->assertRedirect();
        $this->assertNotNull(session('error'));
    }

    public function test_start_rejects_foreign_category_and_long_note(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();

        $otherShop = Shop::factory()->create();
        $otherCategory = TenantContext::runAs($otherShop, fn () => Category::factory()->create(['shop_id' => $otherShop->id]));

        $this->post(route('stock-takes.store'), [
            'category_id' => $otherCategory->id,
        ])->assertSessionHasErrors('category_id');

        $this->post(route('stock-takes.store'), [
            'note' => str_repeat('a', 501),
        ])->assertSessionHasErrors('note');
    }

    public function test_counts_update_saves_blank_unchanged_and_validates(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $product = $this->stockTakeProduct($shop);
        $warehouse = $this->stockTakeWarehouse($shop);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $product, '10.000');

        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        $take->status = StockTakeStatus::Counting;
        $take->save();
        // reopen as counting not needed; start already draft. Record counts allowed when open.

        $item = $take->items()->first();

        // save one count, leave blank for a second item if existed
        $this->post(route('stock-takes.counts.update', $take), [
            'counts' => [
                $item->id => '12.5',
            ],
        ])->assertRedirect();

        $this->assertSame('12.500', (string) StockTakeItem::find($item->id)->counted_qty);

        // blank leaves unchanged (re-submit blank)
        $this->post(route('stock-takes.counts.update', $take), [
            'counts' => [
                $item->id => '',
            ],
        ])->assertRedirect();
        $this->assertSame('12.500', (string) StockTakeItem::find($item->id)->counted_qty);

        // negative rejected
        $this->post(route('stock-takes.counts.update', $take), [
            'counts' => [
                $item->id => '-1',
            ],
        ])->assertSessionHasErrors();

        // too many decimals rejected
        $this->post(route('stock-takes.counts.update', $take), [
            'counts' => [
                $item->id => '1.2345',
            ],
        ])->assertSessionHasErrors();

        // too large rejected
        $this->post(route('stock-takes.counts.update', $take), [
            'counts' => [
                $item->id => '10000000',
            ],
        ])->assertSessionHasErrors();
    }

    public function test_show_renders_each_count_input_once_for_all_stock_take_items(): void
    {
        [$shop, $users] = $this->ownerContext();
        $firstProduct = $this->stockTakeProduct($shop, ['sku' => 'COUNT-ONCE-1']);
        $secondProduct = $this->stockTakeProduct($shop, ['sku' => 'COUNT-ONCE-2']);
        $warehouse = $this->stockTakeWarehouse($shop);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $firstProduct, '10.000');
        $this->stockTakeWarehouseBalance($shop, $warehouse, $secondProduct, '20.000');

        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], [
            'product_ids' => [$firstProduct->id, $secondProduct->id],
        ]);
        $items = $take->items()->get();
        $this->assertCount(2, $items);

        $content = (string) $this->get(route('stock-takes.show', $take))
            ->assertOk()
            ->getContent();

        foreach ($items as $item) {
            $field = 'name="counts['.$item->id.']"';
            $this->assertSame(1, substr_count($content, $field), "Expected one rendered count field for stock take item {$item->id}.");
        }
    }

    public function test_counts_save_round_trip_and_render_saved_value_on_reload(): void
    {
        [$shop, $users] = $this->ownerContext();
        $product = $this->stockTakeProduct($shop);
        $warehouse = $this->stockTakeWarehouse($shop);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $product, '10.000');
        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], ['product_ids' => [$product->id]]);
        $item = $take->items()->firstOrFail();

        $this->post(route('stock-takes.counts.update', $take), [
            'counts' => [$item->id => '12.500'],
        ])->assertRedirect(route('stock-takes.show', $take));

        $this->assertSame('12.500', (string) $item->fresh()->counted_qty);
        $this->get(route('stock-takes.show', $take))
            ->assertOk()
            ->assertSee('name="counts['.$item->id.']"', false)
            ->assertSee('value="12.500"', false);
    }

    public function test_counts_reject_foreign_item_and_over_100_entries(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);

        // foreign item id
        $this->post(route('stock-takes.counts.update', $take), [
            'counts' => [
                999999 => '1',
            ],
        ])->assertSessionHasErrors();

        // over 100 entries
        $counts = [];
        for ($i = 0; $i < 101; $i++) {
            $counts[$i + 1] = '1';
        }
        $this->post(route('stock-takes.counts.update', $take), [
            'counts' => $counts,
        ])->assertSessionHasErrors();
    }

    public function test_counts_rejected_on_cancelled_take(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $this->stockTakeProduct($shop);
        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        app(CancelStockTake::class)->execute($take, $users['Shop Owner']);

        $item = $take->items()->first();
        $this->post(route('stock-takes.counts.update', $take), [
            'counts' => [$item->id => '1'],
        ])->assertForbidden();
    }

    public function test_cancel_via_http(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);

        $this->post(route('stock-takes.cancel', $take))->assertRedirect(route('stock-takes.index'));
        $this->assertSame('cancelled', $take->fresh()->status->value);
    }

    public function test_search_and_uncounted_filter_persist(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $product = $this->stockTakeProduct($shop, ['name' => 'ZZZ Special', 'sku' => 'ZZZ-1']);
        // ensure included by starting a take
        app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);

        $take = StockTake::latest('id')->first();
        $response = $this->get(route('stock-takes.show', ['stockTake' => $take, 'search' => 'ZZZ']));
        $response->assertOk();
        $this->assertStringContainsString('ZZZ Special', (string) $response->getContent());

        $response2 = $this->get(route('stock-takes.show', ['stockTake' => $take, 'uncounted' => '1']));
        $response2->assertOk();
    }

    public function test_rendered_pages_no_raw_keys_en_and_ne(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        $take = StockTake::latest('id')->first();

        foreach (['en', 'ne'] as $locale) {
            $users['Shop Owner']->update(['locale' => $locale]);
            $this->actingAs($users['Shop Owner'])->withSession(['current_shop_id' => $shop->id, 'locale' => $locale]);

            foreach ([
                route('stock-takes.index'),
                route('stock-takes.create'),
                route('stock-takes.show', $take),
            ] as $url) {
                $response = $this->get($url);
                $response->assertOk();
                $content = (string) $response->getContent();
                $this->assertStringNotContainsString('stock_takes.', $content);
            }
        }
    }

    public function test_xss_escaped(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $this->stockTakeProduct($shop, ['name' => '<script>alert(1)</script>']);
        app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        $take = StockTake::latest('id')->first();

        $response = $this->get(route('stock-takes.show', $take));
        $response->assertOk();
        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $content);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $content);
    }

    public function test_sidebar_link_visibility(): void
    {
        [$shop, $roles, $users, $memberships] = $this->stockTakeShopWithRoles();

        // permitted role sees link
        TenantContext::setShop($shop, $memberships['Shop Owner']);
        $this->actingAs($users['Shop Owner'])->withSession(['current_shop_id' => $shop->id]);
        $response = $this->get(route('dashboard'));
        $response->assertOk();
        $this->assertStringContainsString(route('stock-takes.index'), (string) $response->getContent());

        // non-permitted role does not
        TenantContext::setShop($shop, $memberships['Cashier']);
        $this->actingAs($users['Cashier'])->withSession(['current_shop_id' => $shop->id]);
        $response2 = $this->get(route('dashboard'));
        $response2->assertOk();
        $this->assertStringNotContainsString(route('stock-takes.index'), (string) $response2->getContent());
    }
}
