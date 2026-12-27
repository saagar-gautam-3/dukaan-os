<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Actions\Inventory\ReceiveStock;
use App\Actions\Sales\CreateSale;
use App\Actions\Sales\PostSale;
use App\Enums\PaymentMethod;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\RbacService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerAndPosTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private User $cashier;

    private User $owner;

    private Warehouse $warehouse;

    private Unit $unit;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create();
        TenantContext::setShop($this->shop);

        $rbac = app(RbacService::class);
        $roles = $rbac->createDefaultRolesForShop($this->shop);

        // Owner
        $this->owner = User::factory()->create();
        ShopUser::factory()->create([
            'shop_id' => $this->shop->id,
            'user_id' => $this->owner->id,
            'role_id' => $roles['Shop Owner']->id,
            'status' => 'active',
        ]);

        // Cashier
        $this->cashier = User::factory()->create();
        ShopUser::factory()->create([
            'shop_id' => $this->shop->id,
            'user_id' => $this->cashier->id,
            'role_id' => $roles['Cashier']->id,
            'status' => 'active',
        ]);

        $this->warehouse = Warehouse::factory()->create([
            'shop_id' => $this->shop->id,
            'is_default' => true,
        ]);

        $this->unit = Unit::firstOrCreate(['symbol' => 'pkt'], [
            'name' => 'Packet',
            'is_fractional' => false,
        ]);

        $this->category = Category::factory()->create(['shop_id' => $this->shop->id]);
    }

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    public function test_pos_screen_renders_for_cashier(): void
    {
        $response = $this->actingAs($this->cashier)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get('/pos');

        $response->assertStatus(200);
        $response->assertSee(__('sales.pos_title'));
        $response->assertSee('productSearchInput');
    }

    public function test_nepali_customer_validation_messages_render_for_required_and_max_rules(): void
    {
        foreach ([['name' => ''], ['name' => str_repeat('क', 101)]] as $payload) {
            $response = $this->actingAs($this->owner)
                ->withSession(['current_shop_id' => $this->shop->id, 'locale' => 'ne'])
                ->from(route('customers.create'))
                ->post(route('customers.store'), $payload);

            $response->assertRedirect(route('customers.create'));
            $rendered = $this->get(route('customers.create'));
            $rendered->assertSee($payload['name'] === '' ? 'नाम आवश्यक छ।' : 'नाम 100 अक्षरभन्दा लामो हुनु हुँदैन।');
            $rendered->assertDontSee($payload['name'] === '' ? 'The name field is required.' : 'The name field must not be greater than 100 characters.');
        }
    }

    public function test_pos_translations_are_embedded_for_english_and_nepali(): void
    {
        foreach (['en', 'ne'] as $locale) {
            app()->setLocale($locale);
            $response = $this->actingAs($this->cashier)
                ->withSession(['current_shop_id' => $this->shop->id, 'locale' => $locale])
                ->get('/pos');

            $response->assertOk();
            $html = (string) $response->getContent();
            foreach (['ui.no_products_found', 'ui.non_stock', 'ui.no_customer_found', 'ui.items_count'] as $key) {
                self::assertStringContainsString(json_encode(__($key, ['count' => ':count']), JSON_UNESCAPED_SLASHES), $html);
            }
            if ($locale === 'ne') {
                self::assertStringNotContainsString('No products found.', $html);
                self::assertStringNotContainsString('Non-stock', $html);
                self::assertStringNotContainsString('No customer found', $html);
                self::assertStringNotContainsString(':count items', $html);
                self::assertStringContainsString(json_encode('कार्ट खाली गर्ने?', JSON_UNESCAPED_SLASHES), $html);
            }
        }
    }

    public function test_pos_product_search_json_api(): void
    {
        $product = Product::factory()->create([
            'shop_id' => $this->shop->id,
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'name' => 'Wai Wai Noodles',
            'name_ne' => 'वाइवाइ चाउचाउ',
            'sku' => 'WAIWAI-75G',
            'selling_price' => '25.00',
            'track_stock' => true,
            'is_active' => true,
        ]);

        app(ReceiveStock::class)->execute(
            product: $product,
            warehouse: $this->warehouse,
            quantity: '40.0',
            unitCost: '18.0',
            notes: 'Initial stock'
        );

        $response = $this->actingAs($this->cashier)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->getJson('/pos/products?q=Wai');

        $response->assertStatus(200);
        $response->assertJsonFragment([
            'id' => $product->id,
            'name' => 'Wai Wai Noodles',
            'name_ne' => 'वाइवाइ चाउचाउ',
            'sku' => 'WAIWAI-75G',
            'price' => '25.00',
        ]);

        // Search by Nepali name
        $nepaliResponse = $this->actingAs($this->cashier)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->getJson('/pos/products?q='.urlencode('वाइवाइ'));

        $nepaliResponse->assertStatus(200);
        $nepaliResponse->assertJsonFragment([
            'id' => $product->id,
            'name' => 'Wai Wai Noodles',
            'name_ne' => 'वाइवाइ चाउचाउ',
        ]);
    }

    public function test_pos_customer_search_json_api(): void
    {
        $customer = Customer::factory()->create([
            'shop_id' => $this->shop->id,
            'name' => 'Hari Krishna',
            'phone' => '9841234567',
        ]);

        $response = $this->actingAs($this->cashier)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->getJson('/pos/customers?q=Hari');

        $response->assertStatus(200);
        $response->assertJsonFragment([
            'id' => $customer->id,
            'name' => 'Hari Krishna',
            'phone' => '9841234567',
        ]);
    }

    public function test_pos_can_post_sale_immediately(): void
    {
        $product = Product::factory()->create([
            'shop_id' => $this->shop->id,
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'name' => 'Biscuits',
            'sku' => 'BISC-50',
            'selling_price' => '50.00',
            'track_stock' => true,
        ]);

        app(ReceiveStock::class)->execute(
            product: $product,
            warehouse: $this->warehouse,
            quantity: '20.0',
            unitCost: '35.0',
            notes: 'Stock'
        );

        $response = $this->actingAs($this->cashier)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->post('/sales', [
                'warehouse_id' => $this->warehouse->id,
                'post_immediately' => '1',
                'payment_method' => 'cash',
                'payment_amount' => '100.00',
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => '2.000',
                        'unit_price' => '50.00',
                    ],
                ],
            ]);

        $response->assertRedirect();

        $sale = Sale::latest()->first();
        $this->assertNotNull($sale);
        $this->assertTrue($sale->isPosted());
        $this->assertEquals('100.00', $sale->grand_total);
        $this->assertEquals('100.00', $sale->paid_total);
    }

    public function test_pos_duplicate_submission_with_same_idempotency_key_creates_one_sale_and_ledger_set(): void
    {
        $product = Product::factory()->create([
            'shop_id' => $this->shop->id,
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'name' => 'Rice',
            'selling_price' => '50.00',
            'track_stock' => false,
        ]);
        $customer = Customer::factory()->create(['shop_id' => $this->shop->id]);
        $payload = [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $customer->id,
            'idempotency_key' => 'same-pos-request-key-001',
            'post_immediately' => '1',
            'payment_method' => 'cash',
            'payment_amount' => '50.00',
            'items' => [[
                'product_id' => $product->id,
                'quantity' => '1.000',
                'unit_price' => '50.00',
            ]],
        ];

        foreach ([1, 2] as $submission) {
            $response = $this->actingAs($this->cashier)
                ->withSession(['current_shop_id' => $this->shop->id])
                ->postJson('/sales', $payload);
            $response->assertOk()->assertJsonStructure(['sale_id', 'redirect']);
        }

        $this->assertSame(1, Sale::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, PaymentAllocation::count());
        $this->assertSame(2, CustomerLedgerEntry::count());
    }

    public function test_invoice_and_thermal_views_render(): void
    {
        $product = Product::factory()->create([
            'shop_id' => $this->shop->id,
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'name' => 'Juice',
            'selling_price' => '120.00',
            'track_stock' => false,
        ]);

        $sale = app(CreateSale::class)->handle([
            'warehouse_id' => $this->warehouse->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => '1.000',
                    'unit_price' => '120.00',
                ],
            ],
        ]);

        $posted = app(PostSale::class)->handle($sale, $this->cashier->id, [
            'payment_method' => 'cash',
            'payment_amount' => '120.00',
        ]);

        // A4 Invoice view
        $resA4 = $this->actingAs($this->cashier)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get("/sales/{$posted->id}/invoice");

        $resA4->assertStatus(200);
        $resA4->assertSee($posted->invoice_no);
        $resA4->assertSee('Juice');
        $resA4->assertSee('धन्यवाद');
        $resA4->assertSee('/build/assets/standalone-');
        $resA4->assertDontSee('cdn.jsdelivr.net');

        // Thermal 80mm view
        $resThermal = $this->actingAs($this->cashier)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get("/sales/{$posted->id}/thermal");

        $resThermal->assertStatus(200);
        $resThermal->assertSee($posted->invoice_no);
        $resThermal->assertSee('80mm');
        $resThermal->assertSee('धन्यवाद');
        $resThermal->assertSee('/build/assets/print-');
        $resThermal->assertDontSee('fonts.googleapis.com');
    }

    public function test_invoice_polish_for_posted_and_draft_sales_in_en_and_ne(): void
    {
        $fractionalUnit = Unit::firstOrCreate(['symbol' => 'bag'], [
            'name' => 'Bag',
            'is_fractional' => true,
        ]);

        $product = Product::factory()->create([
            'shop_id' => $this->shop->id,
            'category_id' => $this->category->id,
            'unit_id' => $fractionalUnit->id,
            'name' => 'Rice',
            'selling_price' => '120.00',
            'track_stock' => false,
        ]);

        foreach (['en', 'ne'] as $locale) {
            $this->cashier->update(['locale' => $locale]);

            $sale = app(CreateSale::class)->handle([
                'warehouse_id' => $this->warehouse->id,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => '1.000', 'unit_price' => '120.00'],
                    ['product_id' => $product->id, 'quantity' => '1.500', 'unit_price' => '120.00'],
                ],
            ]);

            $posted = app(PostSale::class)->handle($sale, $this->cashier->id, [
                'payment_method' => 'cash',
                'payment_amount' => '300.00',
            ]);

            $one = $locale === 'ne' ? '१' : '1';
            $oneHalf = $locale === 'ne' ? '१.५' : '1.5';
            $billTo = $locale === 'ne' ? 'ग्राहक:' : 'Bill To:';
            $staffFallback = $locale === 'ne' ? 'कर्मचारी' : 'Staff';
            $draftLabel = $locale === 'ne' ? 'मस्यौदा' : 'Draft';
            $postedLabel = $locale === 'ne' ? 'पोस्ट भएको' : 'Posted';

            $resPosted = $this->actingAs($this->cashier)
                ->withSession(['current_shop_id' => $this->shop->id, 'locale' => $locale])
                ->get("/sales/{$posted->id}/invoice");

            $resPosted->assertOk()
                ->assertSee($this->cashier->name)
                ->assertDontSee($staffFallback)
                ->assertSee($one.' bag')
                ->assertSee($oneHalf.' bag')
                ->assertDontSee('.000')
                ->assertSee($billTo)
                ->assertDontSee($postedLabel)
                ->assertDontSee($draftLabel);

            $draft = app(CreateSale::class)->handle([
                'warehouse_id' => $this->warehouse->id,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => '1.000', 'unit_price' => '120.00'],
                    ['product_id' => $product->id, 'quantity' => '1.500', 'unit_price' => '120.00'],
                ],
            ]);

            $resDraft = $this->actingAs($this->cashier)
                ->withSession(['current_shop_id' => $this->shop->id, 'locale' => $locale])
                ->get("/sales/{$draft->id}/invoice");

            $resDraft->assertOk()
                ->assertSee($one.' bag')
                ->assertSee($oneHalf.' bag')
                ->assertDontSee('.000')
                ->assertSee($billTo)
                ->assertSee($draftLabel)
                ->assertDontSee($postedLabel);
        }
    }

    public function test_payment_method_enum_labels_are_translated(): void
    {
        $expected = [
            'en' => ['Cash', 'Bank Transfer', 'QR / eSewa / Khalti'],
            'ne' => ['नगद', 'बैंक ट्रान्सफर', 'QR / eSewa / Khalti'],
        ];

        foreach ($expected as $locale => $labels) {
            app()->setLocale($locale);

            $this->assertSame($labels, [
                PaymentMethod::Cash->label(),
                PaymentMethod::Bank->label(),
                PaymentMethod::Qr->label(),
            ]);
        }
    }

    public function test_payment_method_labels_are_localized_on_sales_views(): void
    {
        $product = Product::factory()->create([
            'shop_id' => $this->shop->id,
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'name' => 'Juice',
            'selling_price' => '120.00',
            'track_stock' => false,
        ]);

        $labels = [
            'cash' => 'ui.payment_cash',
            'bank' => 'ui.bank_transfer',
            'qr' => 'ui.payment_qr',
        ];

        $sales = [];
        foreach (array_keys($labels) as $method) {
            $sale = app(CreateSale::class)->handle([
                'warehouse_id' => $this->warehouse->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => '1.000',
                    'unit_price' => '120.00',
                ]],
            ]);

            $sales[$method] = app(PostSale::class)->handle($sale, $this->cashier->id, [
                'payment_method' => $method,
                'payment_amount' => '120.00',
            ]);
        }

        foreach (['en', 'ne'] as $locale) {
            $this->cashier->forceFill(['locale' => $locale])->save();
            app()->setLocale($locale);

            foreach ($sales as $method => $posted) {
                $label = __($labels[$method]);

                foreach (["/sales/{$posted->id}/invoice", "/sales/{$posted->id}/thermal", "/sales/{$posted->id}"] as $url) {
                    $response = $this->actingAs($this->cashier)->withSession(['current_shop_id' => $this->shop->id])->get($url);
                    $response->assertOk();
                    $response->assertSee($label);
                }

                foreach (["/sales/{$posted->id}/invoice", "/sales/{$posted->id}/thermal"] as $url) {
                    $response = $this->actingAs($this->cashier)->withSession(['current_shop_id' => $this->shop->id])->get($url);
                    $response->assertDontSee($method);
                }
            }
        }
    }

    public function test_sales_documents_use_shop_timezone_for_dates(): void
    {
        $product = Product::factory()->create([
            'shop_id' => $this->shop->id,
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'name' => 'Juice',
            'selling_price' => '120.00',
            'track_stock' => false,
        ]);

        $makeSale = function () use ($product): Sale {
            $sale = app(CreateSale::class)->handle([
                'warehouse_id' => $this->warehouse->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => '1.000',
                    'unit_price' => '120.00',
                ]],
            ]);

            $posted = app(PostSale::class)->handle($sale, $this->cashier->id, [
                'payment_method' => 'cash',
                'payment_amount' => '120.00',
            ]);

            Sale::whereKey($posted->id)->update(['created_at' => '2026-12-11 18:45:00']);

            return $posted->refresh();
        };

        // Asia/Kathmandu (UTC+5:45): 18:45 UTC on the 11th is 00:30 on the 12th.
        $kathmanduSale = $makeSale();

        $invoice = $this->actingAs($this->cashier)->withSession(['current_shop_id' => $this->shop->id])->get("/sales/{$kathmanduSale->id}/invoice");
        $invoice->assertOk();
        $invoice->assertSee('2026-12-12');

        $thermal = $this->actingAs($this->cashier)->withSession(['current_shop_id' => $this->shop->id])->get("/sales/{$kathmanduSale->id}/thermal");
        $thermal->assertOk();
        $thermal->assertSee('2026-12-12 00:30');

        $show = $this->actingAs($this->cashier)->withSession(['current_shop_id' => $this->shop->id])->get("/sales/{$kathmanduSale->id}");
        $show->assertOk();
        $show->assertSee('2026-12-12 00:30');

        // A UTC shop sees the stored value unchanged.
        $this->shop->update(['timezone' => 'UTC']);
        $utcSale = $makeSale();

        $invoice = $this->actingAs($this->cashier)->withSession(['current_shop_id' => $this->shop->id])->get("/sales/{$utcSale->id}/invoice");
        $invoice->assertOk();
        $invoice->assertSee('2026-12-11');

        $thermal = $this->actingAs($this->cashier)->withSession(['current_shop_id' => $this->shop->id])->get("/sales/{$utcSale->id}/thermal");
        $thermal->assertOk();
        $thermal->assertSee('2026-12-11 18:45');
    }

    public function test_customer_crud_flow(): void
    {
        // 1. Create customer
        $resStore = $this->actingAs($this->owner)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->post('/customers', [
                'name' => 'Sita Devi Sharma',
                'phone' => '9801122334',
                'email' => 'sita@example.com',
                'address' => 'Patan, Lalitpur',
                'credit_limit' => '5000.00',
            ]);

        $resStore->assertRedirect('/customers');

        $customer = Customer::where('phone', '9801122334')->first();
        $this->assertNotNull($customer);
        $this->assertEquals('Sita Devi Sharma', $customer->name);

        // 2. View customer details
        $resShow = $this->actingAs($this->owner)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get("/customers/{$customer->id}");

        $resShow->assertStatus(200);
        $resShow->assertSee('Sita Devi Sharma');
        $resShow->assertSee('Patan, Lalitpur');

        // 3. Update customer
        $resUpdate = $this->actingAs($this->owner)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->put("/customers/{$customer->id}", [
                'name' => 'Sita Devi Sharma (Updated)',
                'phone' => '9801122334',
                'credit_limit' => '8000.00',
            ]);

        $resUpdate->assertRedirect("/customers/{$customer->id}");
        $this->assertEquals('Sita Devi Sharma (Updated)', $customer->fresh()->name);
    }
}
