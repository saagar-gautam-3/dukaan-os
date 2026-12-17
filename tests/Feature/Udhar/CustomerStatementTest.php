<?php

declare(strict_types=1);

namespace Tests\Feature\Udhar;

use App\Enums\LedgerEntryType;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use App\Services\RbacService;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class CustomerStatementTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private User $user;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'Asia/Kathmandu'));

        $this->shop = Shop::factory()->create([
            'timezone' => 'Asia/Kathmandu',
            'settings' => ['allow_negative_stock' => false],
        ]);
        TenantContext::setShop($this->shop);

        $rbac = app(RbacService::class);
        $rbac->createDefaultRolesForShop($this->shop);

        $this->user = User::factory()->create();
        ShopUser::factory()->create([
            'shop_id' => $this->shop->id,
            'user_id' => $this->user->id,
            'role_id' => $this->shop->roles()->where('name', 'Shop Owner')->first()->id,
            'status' => 'active',
        ]);

        $this->customer = Customer::factory()->create(['shop_id' => $this->shop->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        TenantContext::reset();

        parent::tearDown();
    }

    public function test_statement_page_shows_opening_rows_closing_and_date_form(): void
    {
        $this->entryAtLocal('2026-12-09 10:00:00', debit: '100.00');
        $this->entryAtLocal(
            '2026-12-10 09:00:00',
            debit: '50.00',
            type: LedgerEntryType::SaleDebit,
            referenceType: 'sale',
            referenceId: 1,
        );
        $this->entryAtLocal(
            '2026-12-10 10:00:00',
            credit: '20.00',
            type: LedgerEntryType::PaymentCredit,
            referenceType: 'payment',
            referenceId: 2,
        );

        $response = $this->actingAs($this->user)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get(route('customers.statement', [
                'customer' => $this->customer,
                'from' => '2026-12-10',
                'to' => '2026-12-10',
            ]));

        $response->assertOk();
        $response->assertSee($this->customer->name);
        $response->assertSee($this->customer->phone);
        $response->assertSee(__('udhar.statement_opening_balance'));
        $response->assertSee(__('udhar.statement_closing_balance'));
        $response->assertSee(__('udhar.statement_type_sale_debit'));
        $response->assertSee('sale #1');
        $response->assertSee(format_npr('100.00'));
        $response->assertSee(format_npr('50.00'));
        $response->assertSee(format_npr('20.00'));
        $response->assertSee(format_npr('130.00'));
        $response->assertSee('value="2026-12-10"', false);
    }

    public function test_statement_period_debit_label_is_correct_in_nepali(): void
    {
        $this->user->forceFill(['locale' => 'ne'])->save();
        app()->setLocale('ne');

        $response = $this->actingAs($this->user)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get(route('customers.statement', $this->customer));

        $response->assertOk();

        $label = __('udhar.statement_period_debit');
        $this->assertStringContainsString('डेबिट', $label);
        $this->assertStringNotContainsString('नाउँ', $label);
        $response->assertSee('अवधिभरिको डेबिट (लिनुपर्ने)');
    }

    public function test_statement_print_is_a4_and_shows_the_full_ledger(): void
    {
        $this->entryAtLocal(
            '2026-12-10 09:00:00',
            debit: '50.00',
            type: LedgerEntryType::SaleDebit,
            referenceType: 'sale',
            referenceId: 1,
        );
        $this->entryAtLocal(
            '2026-12-10 10:00:00',
            credit: '20.00',
            type: LedgerEntryType::PaymentCredit,
        );

        $response = $this->actingAs($this->user)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get(route('customers.statement.print', [
                'customer' => $this->customer,
                'from' => '2026-12-10',
                'to' => '2026-12-10',
            ]));

        $response->assertOk();
        $response->assertSee('size: A4', false);
        $response->assertSee('margin: 12mm', false);
        $response->assertSee($this->customer->name);
        $response->assertSee(__('udhar.statement_type_sale_debit'));
        $response->assertSee('sale #1');
        $response->assertSee(format_npr('50.00'));
        $response->assertSee(format_npr('20.00'));
        $response->assertSee(format_npr('30.00'));
    }

    public function test_statement_csv_streams_bom_rows_totals_and_audits_the_export(): void
    {
        $this->entryAtLocal(
            '2026-12-10 09:00:00',
            debit: '100.00',
            type: LedgerEntryType::SaleDebit,
            referenceType: 'sale',
            referenceId: 1,
        );
        $this->entryAtLocal(
            '2026-12-10 10:00:00',
            credit: '20.00',
            type: LedgerEntryType::PaymentCredit,
        );

        $response = $this->actingAs($this->user)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get(route('customers.statement.csv', [
                'customer' => $this->customer,
                'from' => '2026-12-10',
                'to' => '2026-12-10',
            ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $response->assertDownload('customer-statement-'.$this->customer->id.'-2026-12-10-to-2026-12-10.csv');

        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString(__('udhar.statement_opening_balance'), $content);
        $this->assertStringContainsString(__('udhar.statement_type_sale_debit'), $content);
        $this->assertStringContainsString('sale #1', $content);
        $this->assertStringContainsString('100.00', $content);
        $this->assertStringContainsString('80.00', $content);

        $audit = AuditLog::query()
            ->where('event', 'customer_statement_exported')
            ->where('auditable_id', $this->customer->id)
            ->firstOrFail();

        $auditValues = json_encode($audit->new_values, JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString($this->customer->name, $auditValues);
        $this->assertStringNotContainsString($this->customer->phone, $auditValues);
        $this->assertStringNotContainsString('100.00', $auditValues);
    }

    public function test_statement_csv_neutralizes_formula_cells_and_is_throttled(): void
    {
        $this->entryAtLocal(
            '2026-12-10 09:00:00',
            debit: '10.00',
            referenceType: '+cmd',
            referenceId: 7,
            notes: '=HYPERLINK("https://example.test")',
        );

        $response = $this->actingAs($this->user)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get(route('customers.statement.csv', [
                'customer' => $this->customer,
                'from' => '2026-12-10',
                'to' => '2026-12-10',
            ]));

        $content = $response->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringContainsString("'+cmd #7", $content);

        $route = collect(Route::getRoutes())
            ->first(fn ($route): bool => $route->getName() === 'customers.statement.csv');

        $this->assertNotNull($route);
        $this->assertContains('throttle:30,1', $route->gatherMiddleware());
    }

    public function test_statement_requires_ledger_view_permission(): void
    {
        $role = Role::factory()->create([
            'shop_id' => $this->shop->id,
            'name' => 'No Permissions',
        ]);
        $user = User::factory()->create();
        ShopUser::factory()->create([
            'shop_id' => $this->shop->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'status' => 'active',
        ]);

        foreach (['customers.statement', 'customers.statement.print', 'customers.statement.csv'] as $routeName) {
            $this->actingAs($user)
                ->withSession(['current_shop_id' => $this->shop->id])
                ->get(route($routeName, $this->customer))
                ->assertForbidden();
        }
    }

    public function test_statement_allows_either_udhar_view_or_customers_view(): void
    {
        foreach (['udhar.view', 'customers.view'] as $permissionName) {
            $role = Role::factory()->create([
                'shop_id' => $this->shop->id,
                'name' => 'Statement Viewer '.$permissionName,
            ]);
            $role->permissions()->attach(Permission::where('name', $permissionName)->firstOrFail());

            $user = User::factory()->create();
            ShopUser::factory()->create([
                'shop_id' => $this->shop->id,
                'user_id' => $user->id,
                'role_id' => $role->id,
                'status' => 'active',
            ]);

            foreach (['customers.statement', 'customers.statement.print', 'customers.statement.csv'] as $routeName) {
                $this->actingAs($user)
                    ->withSession(['current_shop_id' => $this->shop->id])
                    ->get(route($routeName, $this->customer))
                    ->assertOk();
            }
        }
    }

    public function test_statement_rejects_a_foreign_customer_with_not_found(): void
    {
        $otherShop = Shop::factory()->create(['timezone' => 'Asia/Kathmandu']);
        $foreignCustomer = TenantContext::runAs(
            $otherShop,
            fn (): Customer => Customer::factory()->create(['shop_id' => $otherShop->id]),
        );

        foreach (['customers.statement', 'customers.statement.print', 'customers.statement.csv'] as $routeName) {
            $this->actingAs($this->user)
                ->withSession(['current_shop_id' => $this->shop->id])
                ->get(route($routeName, $foreignCustomer))
                ->assertNotFound();
        }
    }

    public function test_statement_validates_the_date_order(): void
    {
        $this->actingAs($this->user)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get(route('customers.statement', [
                'customer' => $this->customer,
                'from' => '2026-12-20',
                'to' => '2026-12-10',
            ]))
            ->assertSessionHasErrors('to');
    }

    public function test_customer_detail_shows_the_statement_link(): void
    {
        $this->actingAs($this->user)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get(route('customers.show', $this->customer))
            ->assertOk()
            ->assertSee(route('customers.statement', $this->customer), false);
    }

    private function entryAtLocal(
        string $localDateTime,
        string $debit = '0.00',
        string $credit = '0.00',
        LedgerEntryType $type = LedgerEntryType::ManualDebit,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null,
    ): CustomerLedgerEntry {
        $createdAt = Carbon::parse($localDateTime, 'Asia/Kathmandu')->utc();

        $entry = new CustomerLedgerEntry([
            'customer_id' => $this->customer->id,
            'entry_type' => $type->value,
            'debit' => $debit,
            'credit' => $credit,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes,
        ]);
        $entry->created_at = $createdAt;
        $entry->updated_at = $createdAt;
        $entry->save();

        return $entry;
    }
}
