<?php

declare(strict_types=1);

namespace Tests\Feature\Purchases;

use App\Actions\Inventory\ReturnPurchase;
use App\Actions\Reports\QueryDailySummary;
use App\Enums\PurchaseStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\RbacService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseReturnRenderingTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    private function setupShopAndOwner(): array
    {
        $shop = Shop::factory()->create();
        TenantContext::setShop($shop);
        $roles = app(RbacService::class)->createDefaultRolesForShop($shop);
        $owner = User::factory()->create();
        ShopUser::factory()->create(['shop_id' => $shop->id, 'user_id' => $owner->id, 'role_id' => $roles['Shop Owner']->id, 'status' => 'active']);

        return [$shop, $owner, $roles];
    }

    private function makePostedPurchase(Shop $shop): array
    {
        $warehouse = Warehouse::factory()->create(['shop_id' => $shop->id]);
        $supplier = Supplier::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id]);
        $purchase = Purchase::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id, 'status' => PurchaseStatus::Posted, 'grand_total' => '100.00', 'posted_at' => now()]);
        $item = PurchaseItem::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $purchase->id, 'product_id' => $product->id, 'quantity' => '5.000', 'unit_cost' => '20.00', 'line_total' => '100.00']);

        return compact('warehouse', 'supplier', 'product', 'purchase', 'item');
    }

    public function test_return_form_renders_in_en_and_ne(): void
    {
        foreach (['en', 'ne'] as $locale) {
            app()->setLocale($locale);
            [$shop, $owner, $roles] = $this->setupShopAndOwner();
            $d = $this->makePostedPurchase($shop);
            $response = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.return', $d['purchase']));
            $response->assertOk();
            $content = $response->getContent();
            $this->assertStringNotContainsString('purchases.', $content);
            $this->assertStringContainsString((string) $d['item']->quantity, $content);
            TenantContext::reset();
        }
    }

    public function test_return_form_has_no_note_field(): void
    {
        foreach (['en', 'ne'] as $locale) {
            app()->setLocale($locale);
            [$shop, $owner, $roles] = $this->setupShopAndOwner();
            $d = $this->makePostedPurchase($shop);
            $response = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.return', $d['purchase']));
            $response->assertOk();
            $this->assertStringNotContainsString('name="note"', $response->getContent());
            TenantContext::reset();
        }
    }

    public function test_empty_return_reason_is_rejected(): void
    {
        [$shop, $owner, $roles] = $this->setupShopAndOwner();
        $d = $this->makePostedPurchase($shop);

        $this->actingAs($owner)
            ->withSession(['current_shop_id' => $shop->id])
            ->post(route('purchases.return.store', $d['purchase']), [
                'reason' => '',
                'items' => [['purchase_item_id' => $d['item']->id, 'quantity' => '1.000']],
            ])
            ->assertSessionHasErrors('reason');
    }

    public function test_return_detail_shows_translated_reason_once_without_question_runs(): void
    {
        foreach (['en', 'ne'] as $locale) {
            app()->setLocale($locale);
            [$shop, $owner, $roles] = $this->setupShopAndOwner();
            $d = $this->makePostedPurchase($shop);
            $return = PurchaseReturn::factory()->create([
                'shop_id' => $shop->id,
                'purchase_id' => $d['purchase']->id,
                'reason' => 'damaged',
            ]);
            PurchaseReturnItem::factory()->create(['shop_id' => $shop->id, 'purchase_return_id' => $return->id, 'purchase_item_id' => $d['item']->id, 'product_id' => $d['product']->id]);

            $response = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.returns.show', [$d['purchase'], $return]));
            $response->assertOk();

            $content = $response->getContent();
            $label = __('purchases.return_reason_damaged');
            $this->assertStringContainsString($label, $content);
            $this->assertStringNotContainsString('>damaged<', $content);
            $this->assertSame(1, substr_count($content, $label), "Reason label should appear exactly once for {$locale}");
            $this->assertDoesNotMatchRegularExpression('/\?{3,}/u', $content, "Question-mark run rendered for {$locale}");

            TenantContext::reset();
        }
    }

    public function test_return_form_shows_reduced_returnable_after_partial_return(): void
    {
        [$shop, $owner, $roles] = $this->setupShopAndOwner();
        $d = $this->makePostedPurchase($shop);
        StockBalance::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $d['warehouse']->id, 'product_id' => $d['product']->id, 'quantity' => '10.000']);
        app(ReturnPurchase::class)->handle($d['purchase'], (int) $owner->id, [['purchase_item_id' => $d['item']->id, 'quantity' => '2.000']], 'damaged');
        $response = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.return', $d['purchase']));
        $response->assertOk();
        $this->assertStringContainsString('3.000', $response->getContent());
    }

    public function test_validation_errors_shown_in_nepali_with_old_input(): void
    {
        app()->setLocale('ne');
        [$shop, $owner, $roles] = $this->setupShopAndOwner();
        $d = $this->makePostedPurchase($shop);
        $response = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->post(route('purchases.return.store', $d['purchase']), [
            'reason' => 'bogus',
            'items' => [['purchase_item_id' => $d['item']->id, 'quantity' => '1']],
        ]);
        $response->assertSessionHasErrors();
        $response->assertSessionHasInput('reason');
    }

    public function test_return_detail_renders_with_and_without_logo_footer(): void
    {
        foreach ([true, false] as $with) {
            [$shop, $owner, $roles] = $this->setupShopAndOwner();
            if ($with) {
                $shop->update(['settings' => ['logo_path' => 'logos/test.png', 'invoice_footer' => 'Thank you', 'address' => 'KTM', 'pan_number' => '123']]);
            }
            $d = $this->makePostedPurchase($shop);
            $return = PurchaseReturn::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $d['purchase']->id]);
            PurchaseReturnItem::factory()->create(['shop_id' => $shop->id, 'purchase_return_id' => $return->id, 'purchase_item_id' => $d['item']->id, 'product_id' => $d['product']->id]);
            $response = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.returns.show', [$d['purchase'], $return]));
            $response->assertOk();
            if ($with) {
                $this->assertStringContainsString('Thank you', $response->getContent());
            }
            TenantContext::reset();
        }
    }

    public function test_return_dates_use_shop_timezone(): void
    {
        [$shop, $owner, $roles] = $this->setupShopAndOwner();
        $d = $this->makePostedPurchase($shop);
        $return = PurchaseReturn::factory()->create([
            'shop_id' => $shop->id,
            'purchase_id' => $d['purchase']->id,
            'processed_at' => '2026-06-15 18:45:00',
        ]);
        PurchaseReturnItem::factory()->create(['shop_id' => $shop->id, 'purchase_return_id' => $return->id, 'purchase_item_id' => $d['item']->id, 'product_id' => $d['product']->id]);

        // Asia/Kathmandu (UTC+5:45): 18:45 UTC on the 15th is 00:30 on the 16th.
        $print = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.returns.show', [$d['purchase'], $return]));
        $print->assertOk();
        $print->assertSee('2026-06-16');

        $purchasePage = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.show', $d['purchase']));
        $purchasePage->assertOk();
        $purchasePage->assertSee('2026-06-16');

        // UTC shop shows the stored value unchanged.
        $shop->update(['timezone' => 'UTC']);

        $print = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.returns.show', [$d['purchase'], $return]));
        $print->assertOk();
        $print->assertSee('2026-06-15');

        $purchasePage = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.show', $d['purchase']));
        $purchasePage->assertOk();
        $purchasePage->assertSee('2026-06-15');
    }

    public function test_purchase_page_lists_returns_and_index_shows_indicator(): void
    {
        [$shop, $owner, $roles] = $this->setupShopAndOwner();
        $d = $this->makePostedPurchase($shop);
        $return = PurchaseReturn::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $d['purchase']->id, 'return_no' => 'PRET-TEST-001']);
        $response = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.show', $d['purchase']));
        $response->assertOk();
        $this->assertStringContainsString('PRET-TEST-001', $response->getContent());
        $response->assertSeeInOrder([__('purchases.grand_total'), __('common.actions')]);
        $index = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.index'));
        $index->assertOk();
        $this->assertStringContainsString(__('purchases.returned'), $index->getContent());
    }

    public function test_supplier_ledger_shows_readable_return_label(): void
    {
        [$shop, $owner, $roles] = $this->setupShopAndOwner();
        $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id]);
        $label = __('suppliers.entry_type.purchase_return_credit');
        $this->assertNotSame('suppliers.entry_type.purchase_return_credit', $label);
    }

    public function test_daily_summary_purchases_net_and_date_isolation(): void
    {
        [$shop, $owner, $roles] = $this->setupShopAndOwner();
        $d = $this->makePostedPurchase($shop);
        $summary1 = app(QueryDailySummary::class)->handle($shop, now($shop->timezone)->toDateString());
        $this->assertSame('100.00', $summary1['purchases']['gross']);
        // create a return today
        StockBalance::factory()->create(['shop_id' => $shop->id, 'warehouse_id' => $d['warehouse']->id, 'product_id' => $d['product']->id, 'quantity' => '10.000']);
        app(ReturnPurchase::class)->handle($d['purchase'], (int) $owner->id, [['purchase_item_id' => $d['item']->id, 'quantity' => '1.000']], 'damaged');
        $summary2 = app(QueryDailySummary::class)->handle($shop, now($shop->timezone)->toDateString());
        $this->assertSame('80.00', $summary2['purchases']['total']);
        // earlier day unaffected: query yesterday
        $yesterday = now($shop->timezone)->subDay()->toDateString();
        $summaryY = app(QueryDailySummary::class)->handle($shop, $yesterday);
        $this->assertSame('0.00', $summaryY['purchases']['total']);
    }

    public function test_xss_note_is_escaped_on_detail_page(): void
    {
        [$shop, $owner, $roles] = $this->setupShopAndOwner();
        $d = $this->makePostedPurchase($shop);
        $return = PurchaseReturn::factory()->create(['shop_id' => $shop->id, 'purchase_id' => $d['purchase']->id, 'reason' => '<script>alert(1)</script>']);
        PurchaseReturnItem::factory()->create(['shop_id' => $shop->id, 'purchase_return_id' => $return->id, 'purchase_item_id' => $d['item']->id, 'product_id' => $d['product']->id]);
        $response = $this->actingAs($owner)->withSession(['current_shop_id' => $shop->id])->get(route('purchases.returns.show', [$d['purchase'], $return]));
        $response->assertOk();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $response->getContent());
    }
}
