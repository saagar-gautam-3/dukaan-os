<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Actions\Dashboard\GetDashboardStats;
use App\Actions\Reports\QueryDailySummary;
use App\Enums\StockTakeStatus;
use App\Models\Category;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\StockTake;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ProfitReportService;
use App\Services\RbacService;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProfitReportStockTakeTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private User $user;

    private Warehouse $warehouse;

    private Unit $unit;

    private Category $category;

    private ProfitReportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create(['timezone' => 'Asia/Kathmandu']);
        TenantContext::setShop($this->shop);

        app(RbacService::class)->createDefaultRolesForShop($this->shop);

        $this->user = User::factory()->create(['locale' => 'en']);
        ShopUser::factory()->create([
            'shop_id' => $this->shop->id,
            'user_id' => $this->user->id,
            'role_id' => $this->shop->roles()->where('name', 'Shop Owner')->firstOrFail()->id,
            'status' => 'active',
        ]);

        $this->warehouse = Warehouse::factory()->create([
            'shop_id' => $this->shop->id,
            'is_default' => true,
        ]);
        $this->unit = Unit::factory()->create();
        $this->category = Category::factory()->create(['shop_id' => $this->shop->id]);
        $this->service = app(ProfitReportService::class);
    }

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    private function today(): string
    {
        return Carbon::now('Asia/Kathmandu')->toDateString();
    }

    private function todayRange(): array
    {
        return $this->service->resolveDateRange('today', 'Asia/Kathmandu');
    }

    private function customRange(string $date): array
    {
        return $this->service->resolveDateRange('custom', 'Asia/Kathmandu', $date, $date);
    }

    private function postedSale(string $grandTotal = '1000.00', string $unitCost = '400.00'): Sale
    {
        $product = Product::factory()->create([
            'shop_id' => $this->shop->id,
            'unit_id' => $this->unit->id,
            'category_id' => $this->category->id,
            'cost_price' => $unitCost,
            'selling_price' => $grandTotal,
            'track_stock' => false,
        ]);

        $sale = Sale::factory()->posted()->create([
            'shop_id' => $this->shop->id,
            'warehouse_id' => $this->warehouse->id,
            'subtotal' => $grandTotal,
            'grand_total' => $grandTotal,
            'paid_total' => $grandTotal,
            'posted_at' => now(),
        ]);

        SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => '1.000',
            'unit_price' => $grandTotal,
            'unit_cost' => $unitCost,
            'discount' => '0.00',
            'tax' => '0.00',
            'line_total' => $grandTotal,
        ]);

        return $sale;
    }

    private function expense(string $amount, ?string $date = null): Expense
    {
        return Expense::factory()->create([
            'shop_id' => $this->shop->id,
            'category_id' => ExpenseCategory::factory()->create(['shop_id' => $this->shop->id])->id,
            'amount' => $amount,
            'expense_date' => $date ?? $this->today(),
            'created_by' => $this->user->id,
        ]);
    }

    private function stockTake(
        string $loss,
        string $gain,
        StockTakeStatus $status = StockTakeStatus::Completed,
        ?Carbon $completedAt = null
    ): StockTake {
        return StockTake::factory()->create([
            'shop_id' => $this->shop->id,
            'status' => $status,
            'started_by' => $this->user->id,
            'completed_by' => $this->user->id,
            'started_at' => now(),
            'completed_at' => $completedAt ?? now(),
            'total_loss_value' => $loss,
            'total_gain_value' => $gain,
        ]);
    }

    public function test_no_stock_takes_keeps_existing_profit_numbers(): void
    {
        $this->postedSale();
        $this->expense('100.00');

        $summary = $this->service->summary($this->shop->id, $this->todayRange());

        $this->assertSame('1000.00', $summary['gross_sales']);
        $this->assertSame('600.00', $summary['gross_profit']);
        $this->assertSame('100.00', $summary['total_expenses']);
        $this->assertSame('500.00', $summary['net_profit']);
        $this->assertSame('0.00', $summary['stock_take_loss']);
        $this->assertSame('0.00', $summary['stock_take_gain']);
        $this->assertSame('500.00', $summary['net_profit_after_stock_take']);

        $response = $this->actingAs($this->user)
            ->withSession(['current_shop_id' => $this->shop->id, 'locale' => 'en'])
            ->get(route('reports.profit'));

        $response->assertOk()
            ->assertDontSee('Stock take loss')
            ->assertDontSee('Stock take gain');
    }

    public function test_completed_take_with_loss_only_reduces_adjusted_net_profit(): void
    {
        $this->postedSale();
        $before = $this->service->summary($this->shop->id, $this->todayRange());

        $this->stockTake('100.00', '0.00');

        $summary = $this->service->summary($this->shop->id, $this->todayRange());

        $this->assertSame('100.00', $summary['stock_take_loss']);
        $this->assertSame('0.00', $summary['stock_take_gain']);
        $this->assertSame($before['net_profit'], $summary['net_profit']);
        $this->assertSame(
            bcsub($before['net_profit'], '100.00', 2),
            $summary['net_profit_after_stock_take']
        );
    }

    public function test_completed_take_with_gain_only_increases_adjusted_net_profit(): void
    {
        $this->postedSale();
        $before = $this->service->summary($this->shop->id, $this->todayRange());

        $this->stockTake('0.00', '50.00');

        $summary = $this->service->summary($this->shop->id, $this->todayRange());

        $this->assertSame('0.00', $summary['stock_take_loss']);
        $this->assertSame('50.00', $summary['stock_take_gain']);
        $this->assertSame($before['net_profit'], $summary['net_profit']);
        $this->assertSame(
            bcadd($before['net_profit'], '50.00', 2),
            $summary['net_profit_after_stock_take']
        );
    }

    public function test_completed_take_with_both_loss_and_gain(): void
    {
        $this->postedSale();
        $before = $this->service->summary($this->shop->id, $this->todayRange());

        $this->stockTake('100.00', '25.00');

        $summary = $this->service->summary($this->shop->id, $this->todayRange());

        $this->assertSame('100.00', $summary['stock_take_loss']);
        $this->assertSame('25.00', $summary['stock_take_gain']);
        $this->assertSame(
            bcadd(bcsub($before['net_profit'], '100.00', 2), '25.00', 2),
            $summary['net_profit_after_stock_take']
        );
    }

    public function test_counting_cancelled_and_draft_takes_are_ignored(): void
    {
        $this->stockTake('10.00', '1.00', StockTakeStatus::Counting);
        $this->stockTake('20.00', '2.00', StockTakeStatus::Cancelled);
        $this->stockTake('30.00', '3.00', StockTakeStatus::Draft);

        $summary = $this->service->summary($this->shop->id, $this->todayRange());

        $this->assertSame('0.00', $summary['stock_take_loss']);
        $this->assertSame('0.00', $summary['stock_take_gain']);
    }

    public function test_take_completed_outside_the_range_is_ignored(): void
    {
        $today = $this->today();
        $yesterday = Carbon::parse($today, 'Asia/Kathmandu')->subDay()->toDateString();

        $this->stockTake(
            '50.00',
            '5.00',
            StockTakeStatus::Completed,
            Carbon::parse($yesterday.' 12:00:00', 'Asia/Kathmandu')->utc()
        );

        $summary = $this->service->summary($this->shop->id, $this->customRange($today));

        $this->assertSame('0.00', $summary['stock_take_loss']);
        $this->assertSame('0.00', $summary['stock_take_gain']);
    }

    public function test_first_and_last_day_boundaries_use_shop_timezone(): void
    {
        $today = $this->today();
        $start = Carbon::parse($today.' 00:00:00', 'Asia/Kathmandu');
        $last = Carbon::parse($today.' 23:59:59', 'Asia/Kathmandu');

        $this->stockTake('10.00', '0.00', StockTakeStatus::Completed, $start->copy()->utc());
        $this->stockTake('20.00', '0.00', StockTakeStatus::Completed, $start->copy()->subSecond()->utc());
        $this->stockTake('30.00', '0.00', StockTakeStatus::Completed, $last->copy()->utc());
        $this->stockTake('40.00', '0.00', StockTakeStatus::Completed, $start->copy()->addDay()->utc());

        $summary = $this->service->summary($this->shop->id, $this->customRange($today));

        $this->assertSame('40.00', $summary['stock_take_loss']);
        $this->assertSame('0.00', $summary['stock_take_gain']);
    }

    public function test_two_completed_takes_are_summed(): void
    {
        $this->stockTake('10.25', '0.00');
        $this->stockTake('20.75', '0.00');

        $summary = $this->service->summary($this->shop->id, $this->todayRange());

        $this->assertSame('31.00', $summary['stock_take_loss']);
    }

    public function test_another_shop_stock_take_never_leaks(): void
    {
        $otherShop = Shop::factory()->create(['timezone' => 'Asia/Kathmandu']);

        TenantContext::runAs($otherShop, function () use ($otherShop): void {
            StockTake::factory()->create([
                'shop_id' => $otherShop->id,
                'status' => StockTakeStatus::Completed,
                'started_by' => $this->user->id,
                'completed_by' => $this->user->id,
                'started_at' => now(),
                'completed_at' => now(),
                'total_loss_value' => '9999.00',
                'total_gain_value' => '8888.00',
            ]);
        });

        TenantContext::setShop($this->shop);

        $summary = $this->service->summary($this->shop->id, $this->todayRange());

        $this->assertSame('0.00', $summary['stock_take_loss']);
        $this->assertSame('0.00', $summary['stock_take_gain']);
    }

    public function test_decimal_values_are_exact(): void
    {
        $this->postedSale();
        $this->expense('100.00');
        $before = $this->service->summary($this->shop->id, $this->todayRange());

        $this->stockTake('1234.56', '0.07');

        $summary = $this->service->summary($this->shop->id, $this->todayRange());

        $this->assertSame('500.00', $before['net_profit']);
        $this->assertSame('1234.56', $summary['stock_take_loss']);
        $this->assertSame('0.07', $summary['stock_take_gain']);
        $this->assertSame(
            bcadd(bcsub($before['net_profit'], '1234.56', 2), '0.07', 2),
            $summary['net_profit_after_stock_take']
        );
    }

    public function test_profit_page_shows_translated_stock_take_rows_in_en_and_ne(): void
    {
        $this->stockTake('123.45', '6.78');

        foreach (['en', 'ne'] as $locale) {
            $this->user->update(['locale' => $locale]);

            $response = $this->actingAs($this->user)
                ->withSession(['current_shop_id' => $this->shop->id, 'locale' => $locale])
                ->get(route('reports.profit'));

            $response->assertOk()
                ->assertSee(trans('reports.stock_take_loss', [], $locale))
                ->assertSee(trans('reports.stock_take_gain', [], $locale))
                ->assertDontSee('reports.', false)
                ->assertDontSee('stock_take_loss', false)
                ->assertDontSee('stock_take_gain', false);
        }
    }

    public function test_other_profit_consumers_keep_using_gross_profit(): void
    {
        $this->postedSale();
        $before = $this->service->summary($this->shop->id, $this->todayRange());

        $this->stockTake('50.00', '10.00');

        $after = $this->service->summary($this->shop->id, $this->todayRange());
        $dashboard = app(GetDashboardStats::class)->handle();
        $daily = app(QueryDailySummary::class)->handle($this->shop, $this->today());

        $this->assertSame($before['gross_profit'], $after['gross_profit']);
        $this->assertSame($before['net_profit'], $after['net_profit']);
        $this->assertSame($before['gross_profit'], $dashboard['estimatedProfit']);
        $this->assertSame($before['gross_profit'], $daily['sales']['gross_profit']);
    }
}
