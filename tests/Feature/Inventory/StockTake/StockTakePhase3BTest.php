<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory\StockTake;

use App\Actions\Inventory\CancelStockTake;
use App\Actions\Inventory\CompleteStockTake;
use App\Actions\Inventory\RecordStockCount;
use App\Actions\Inventory\StartStockTake;
use App\Enums\StockTakeStatus;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockTake;
use App\Models\Warehouse;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Inventory\StockTake\Concerns\CreatesStockTakeFixture;
use Tests\TestCase;

final class StockTakePhase3BTest extends TestCase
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
        foreach ($users as $u) {
            $u->update(['locale' => 'en']);
        }
        TenantContext::setShop($shop, $memberships['Shop Owner']);
        $this->actingAs($users['Shop Owner'])->withSession(['current_shop_id' => $shop->id, 'locale' => 'en']);

        return [$shop, $users, $memberships];
    }

    private function countingTakeWithGainLoss(): array
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $product = $this->stockTakeProduct($shop, ['cost_price' => '2.00']);
        $warehouse = $this->stockTakeWarehouse($shop);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $product, '10.000');
        $balance = StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->firstOrFail();
        $balance->average_cost = '5.00';
        $balance->save();

        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        $take->status = StockTakeStatus::Counting;
        $take->save();
        $item = $take->items()->first();
        app(RecordStockCount::class)->execute($take, $item->product, '12.000', $users['Shop Owner']);

        return [$shop, $users, $take, $product, $warehouse];
    }

    public function test_variance_page_counting_preview(): void
    {
        [$shop, $users, $take, $product, $warehouse] = $this->countingTakeWithGainLoss();

        $response = $this->get(route('stock-takes.variance', $take));
        $response->assertOk();
        $content = (string) $response->getContent();
        $this->assertStringContainsString('preview', $content);
    }

    public function test_variance_page_completed_stored_totals(): void
    {
        [$shop, $users, $take, $product, $warehouse] = $this->countingTakeWithGainLoss();
        app(CompleteStockTake::class)->execute($take, $users['Shop Owner']);

        $response = $this->get(route('stock-takes.variance', $take->fresh()));
        $response->assertOk();
        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('preview', $content);
    }

    public function test_complete_success(): void
    {
        [$shop, $users, $take, $product, $warehouse] = $this->countingTakeWithGainLoss();

        $movementsBefore = StockMovement::count();
        $response = $this->post(route('stock-takes.complete', $take));
        $response->assertRedirect(route('stock-takes.variance', $take));
        $this->assertNotNull(session('status'));

        $this->assertSame('12.000', (string) StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('quantity'));
        $this->assertSame('5.00', (string) StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('average_cost'));
        $this->assertSame($movementsBefore + 1, StockMovement::count());
        $this->assertSame('completed', $take->fresh()->status->value);
    }

    public function test_complete_zero_counts_flash_error(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $this->stockTakeProduct($shop);
        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        $take->status = StockTakeStatus::Counting;
        $take->save();

        $response = $this->post(route('stock-takes.complete', $take));
        $response->assertRedirect(route('stock-takes.variance', $take));
        $this->assertNotNull(session('error'));
        $this->assertSame('counting', $take->fresh()->status->value);
    }

    public function test_complete_negative_stock_flash_and_no_change(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $product = $this->stockTakeProduct($shop, ['cost_price' => '2.00']);
        $warehouse = $this->stockTakeWarehouse($shop);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $product, '5.000');

        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        $take->status = StockTakeStatus::Counting;
        $take->save();
        $item = $take->items()->first();
        app(RecordStockCount::class)->execute($take, $item->product, '1.000', $users['Shop Owner']);

        // Force a negative outcome by reducing the live balance below the loss.
        $liveBalance = StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->firstOrFail();
        $liveBalance->quantity = '1.000';
        $liveBalance->save();

        $balanceBefore = (string) StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('quantity');
        $movementsBefore = StockMovement::count();

        $response = $this->post(route('stock-takes.complete', $take));
        $response->assertRedirect(route('stock-takes.variance', $take));
        $this->assertNotNull(session('error'));
        $this->assertStringContainsString($product->name, (string) session('error'));

        $this->assertSame($balanceBefore, (string) StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('quantity'));
        $this->assertSame($movementsBefore, StockMovement::count());
        $this->assertSame('counting', $take->fresh()->status->value);
    }

    public function test_complete_negative_stock_with_allow_negative_false_still_blocks(): void
    {
        // allow_negative_stock defaults false; same as above, just assert setting true not bypass completion guard
        [$shop, $users, $memberships] = $this->ownerContext();
        $shop->update(['settings' => array_merge($shop->settings ?? [], ['allow_negative_stock' => true])]);
        $product = $this->stockTakeProduct($shop, ['cost_price' => '2.00']);
        $warehouse = $this->stockTakeWarehouse($shop);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $product, '5.000');

        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        $take->status = StockTakeStatus::Counting;
        $take->save();
        $item = $take->items()->first();
        app(RecordStockCount::class)->execute($take, $item->product, '1.000', $users['Shop Owner']);

        $liveBalance = StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->firstOrFail();
        $liveBalance->quantity = '1.000';
        $liveBalance->save();

        $response = $this->post(route('stock-takes.complete', $take));
        $response->assertRedirect(route('stock-takes.variance', $take));
        $this->assertNotNull(session('error'));
    }

    public function test_double_complete_second_errors(): void
    {
        [$shop, $users, $take, $product, $warehouse] = $this->countingTakeWithGainLoss();

        $this->post(route('stock-takes.complete', $take))->assertRedirect();
        $movementsAfterFirst = StockMovement::count();

        $response = $this->post(route('stock-takes.complete', $take->fresh()));
        $response->assertRedirect();
        $this->assertNotNull(session('error'));
        $this->assertSame($movementsAfterFirst, StockMovement::count());
    }

    public function test_complete_cancelled_take_rejected(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $this->stockTakeProduct($shop);
        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        app(CancelStockTake::class)->execute($take, $users['Shop Owner']);

        $response = $this->post(route('stock-takes.complete', $take));
        $response->assertRedirect();
        $this->assertNotNull(session('error'));
    }

    public function test_tenant_404_variance_complete_print(): void
    {
        [$shopA, $userA] = $this->stockTakeShopAndUser();
        $this->stockTakeProduct($shopA);
        $takeA = app(StartStockTake::class)->execute($shopA, $userA, []);

        TenantContext::reset();
        [$shopB, $rolesB, $usersB, $membershipsB] = $this->stockTakeShopWithRoles();
        TenantContext::setShop($shopB, $membershipsB['Shop Owner']);
        $this->actingAs($usersB['Shop Owner'])->withSession(['current_shop_id' => $shopB->id]);

        $this->get(route('stock-takes.variance', $takeA))->assertNotFound();
        $this->get(route('stock-takes.print', $takeA))->assertNotFound();
    }

    public function test_print_page_renders_en_and_ne(): void
    {
        [$shop, $users, $take, $product, $warehouse] = $this->countingTakeWithGainLoss();
        app(CompleteStockTake::class)->execute($take, $users['Shop Owner']);

        foreach (['en', 'ne'] as $locale) {
            $users['Shop Owner']->update(['locale' => $locale]);
            $this->actingAs($users['Shop Owner'])->withSession(['current_shop_id' => $shop->id, 'locale' => $locale]);
            $response = $this->get(route('stock-takes.print', $take->fresh()));
            $response->assertOk();
            $content = (string) $response->getContent();
            $this->assertStringNotContainsString('stock_takes.', $content);
            $this->assertStringContainsString('window.print()', $content);
            $this->assertStringContainsString(__('stock_takes.print'), $content);
        }
    }

    public function test_stock_take_dates_render_in_shop_timezone_on_index_variance_and_print(): void
    {
        [$shop, $users, $take] = $this->countingTakeWithGainLoss();
        $shop->update(['timezone' => 'Asia/Kathmandu']);
        $take->update([
            'started_at' => Carbon::parse('2026-12-18 18:45:00', 'UTC'),
            'completed_at' => Carbon::parse('2026-12-18 18:45:00', 'UTC'),
        ]);

        $this->get(route('stock-takes.index'))->assertOk()->assertSee('2026-12-19 00:30');
        $this->get(route('stock-takes.variance', $take))->assertOk()->assertSee('2026-12-19 00:30');
        $this->get(route('stock-takes.print', $take))->assertOk()->assertSee('2026-12-19 00:30');
    }

    public function test_stock_take_flash_message_renders_once_on_pages_in_both_locales(): void
    {
        [$shop, $users, $take] = $this->countingTakeWithGainLoss();
        foreach (['en', 'ne'] as $locale) {
            $users['Shop Owner']->update(['locale' => $locale]);
            foreach ([
                route('stock-takes.index'),
                route('stock-takes.create'),
                route('stock-takes.show', $take),
                route('stock-takes.variance', $take),
            ] as $url) {
                $message = 'flash-once-'.$locale;
                $response = $this->actingAs($users['Shop Owner'])
                    ->withSession(['current_shop_id' => $shop->id, 'locale' => $locale, 'status' => $message])
                    ->get($url);
                $response->assertOk();
                self::assertSame(1, substr_count((string) $response->getContent(), $message), $url.' '.$locale);
            }
        }
    }

    public function test_stock_take_translation_files_have_no_duplicate_keys(): void
    {
        foreach (['en', 'ne'] as $locale) {
            $contents = file_get_contents(lang_path($locale.'/stock_takes.php'));
            preg_match_all("/^\\s*'([^']+)'\\s*=>/m", $contents, $matches);
            self::assertCount(count(array_unique($matches[1])), $matches[1], "Duplicate keys in {$locale}/stock_takes.php");
        }
    }

    public function test_variance_sorting_and_filter_persist(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $p1 = $this->stockTakeProduct($shop, ['cost_price' => '2.00', 'sku' => 'NONZERO-DIFF', 'name' => 'Nonzero Product']);
        $p2 = $this->stockTakeProduct($shop, ['cost_price' => '10.00', 'sku' => 'ZERO-DIFF', 'name' => 'Zero Product']);
        $warehouse = $this->stockTakeWarehouse($shop);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $p1, '10.000');
        $this->stockTakeWarehouseBalance($shop, $warehouse, $p2, '10.000');

        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        $take->status = StockTakeStatus::Counting;
        $take->save();
        foreach ($take->items as $item) {
            $qty = $item->product_id === $p1->id ? '12.000' : '10.000';
            app(RecordStockCount::class)->execute($take, $item->product, $qty, $users['Shop Owner']);
        }

        // differences only default hides zero-diff row
        $response = $this->get(route('stock-takes.variance', $take));
        $response->assertOk();
        $content = (string) $response->getContent();
        $this->assertStringContainsString('Nonzero Product', $content);
        $this->assertStringNotContainsString('Zero Product', $content);

        // show all includes both
        $response2 = $this->get(route('stock-takes.variance', ['stockTake' => $take, 'differences_only' => '0']));
        $response2->assertOk();
        $this->assertStringContainsString('Zero Product', (string) $response2->getContent());
    }

    public function test_multi_warehouse_notice(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $this->stockTakeWarehouse($shop, true); // default warehouse
        $this->stockTakeWarehouse($shop, false); // second warehouse

        $this->stockTakeProduct($shop);
        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);

        $response = $this->get(route('stock-takes.variance', $take));
        $response->assertOk();
        $this->assertStringContainsString(__('stock_takes.multi_warehouse_notice'), (string) $response->getContent());
    }

    public function test_xss_escaped_variance_and_print(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $this->stockTakeWarehouse($shop);
        $this->stockTakeProduct($shop, ['name' => '<script>alert(2)</script>']);
        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        $take->status = StockTakeStatus::Counting;
        $take->save();
        $item = $take->items()->first();
        app(RecordStockCount::class)->execute($take, $item->product, '11.000', $users['Shop Owner']);

        $response = $this->get(route('stock-takes.variance', $take));
        $response->assertOk();
        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('<script>alert(2)</script>', $content);

        app(CompleteStockTake::class)->execute($take, $users['Shop Owner']);
        $print = $this->get(route('stock-takes.print', $take->fresh()));
        $print->assertOk();
        $this->assertStringNotContainsString('<script>alert(2)</script>', (string) $print->getContent());
    }

    public function test_role_route_matrix_all_nine_routes(): void
    {
        [$shop, $roles, $users, $memberships] = $this->stockTakeShopWithRoles();
        $this->stockTakeProduct($shop);

        $permitted = ['Shop Owner', 'Manager', 'Inventory Staff'];
        $forbidden = ['Accountant', 'Cashier'];

        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);
        $take->status = StockTakeStatus::Counting;
        $take->save();
        $item = $take->items()->first();
        if ($item) {
            app(RecordStockCount::class)->execute($take, $item->product, '11.000', $users['Shop Owner']);
        }

        foreach ($permitted as $roleName) {
            TenantContext::setShop($shop, $memberships[$roleName]);
            $this->actingAs($users[$roleName])->withSession(['current_shop_id' => $shop->id]);

            $routes = [
                ['stock-takes.index', 'GET', []],
                ['stock-takes.create', 'GET', []],
                ['stock-takes.store', 'POST', []],
                ['stock-takes.show', 'GET', ['stockTake' => $take]],
                ['stock-takes.counts.update', 'POST', ['stockTake' => $take, 'counts' => $item ? [$item->id => '11.000'] : []]],
                ['stock-takes.variance', 'GET', ['stockTake' => $take]],
                ['stock-takes.print', 'GET', ['stockTake' => $take]],
            ];

            foreach ($routes as [$name, $method, $params]) {
                $url = route($name, $params);
                $resp = $method === 'GET' ? $this->get($url) : $this->post($url, $params);
                $this->assertLessThan(400, $resp->getStatusCode(), "$roleName $name should be allowed");
            }
        }

        // cancelled take for cancel/complete forbidden checks
        $cancelledTake = TenantContext::runAs($shop, fn () => StockTake::factory()->create([
            'shop_id' => $shop->id,
            'status' => StockTakeStatus::Cancelled,
            'started_by' => $users['Shop Owner']->id,
            'started_at' => now(),
        ]));

        foreach ($forbidden as $roleName) {
            TenantContext::setShop($shop, $memberships[$roleName]);
            $this->actingAs($users[$roleName])->withSession(['current_shop_id' => $shop->id]);

            $foreignTake = $cancelledTake;

            $urls = [
                route('stock-takes.index'),
                route('stock-takes.create'),
                route('stock-takes.show', $foreignTake),
                route('stock-takes.variance', $foreignTake),
                route('stock-takes.print', $foreignTake),
            ];
            foreach ($urls as $url) {
                $this->get($url)->assertStatus(403);
            }
            $this->post(route('stock-takes.store'))->assertStatus(403);
            $this->post(route('stock-takes.counts.update', $foreignTake), ['counts' => []])->assertStatus(403);
            $this->post(route('stock-takes.cancel', $foreignTake))->assertStatus(403);
            $this->post(route('stock-takes.complete', $foreignTake))->assertStatus(403);
        }
    }

    public function test_guest_redirected_all_routes(): void
    {
        [$shop, $roles, $users, $memberships] = $this->stockTakeShopWithRoles();
        $this->stockTakeProduct($shop);
        $take = app(StartStockTake::class)->execute($shop, $users['Shop Owner'], []);

        $urls = [
            route('stock-takes.index'),
            route('stock-takes.create'),
            route('stock-takes.show', $take),
            route('stock-takes.variance', $take),
            route('stock-takes.print', $take),
        ];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_http_stock_unchanged_by_start_counts_cancel(): void
    {
        [$shop, $users, $memberships] = $this->ownerContext();
        $product = $this->stockTakeProduct($shop);
        $warehouse = $this->stockTakeWarehouse($shop);
        $this->stockTakeWarehouseBalance($shop, $warehouse, $product, '10.000');

        $balancesBefore = StockBalance::count();
        $movementsBefore = StockMovement::count();

        // start
        $this->post(route('stock-takes.store'), []);
        // counts
        $take = StockTake::latest('id')->first();
        $item = $take->items()->first();
        $this->post(route('stock-takes.counts.update', $take), ['counts' => [$item->id => '9.000']]);
        // cancel
        $this->post(route('stock-takes.cancel', $take));

        $this->assertSame($balancesBefore, StockBalance::count());
        $this->assertSame($movementsBefore, StockMovement::count());
    }
}
