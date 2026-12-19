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
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CustomerStatementHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const ROUTES = [
        'customers.statement',
        'customers.statement.print',
        'customers.statement.csv',
    ];

    private Shop $shop;

    private User $owner;

    private Customer $customer;

    private string $originalLocale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalLocale = app()->getLocale();
        Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'Asia/Kathmandu'));

        $this->shop = Shop::factory()->create([
            'timezone' => 'Asia/Kathmandu',
            'settings' => ['allow_negative_stock' => false],
        ]);
        TenantContext::setShop($this->shop);
        app(RbacService::class)->createDefaultRolesForShop($this->shop);

        $this->owner = $this->memberWith(['udhar.view', 'customers.view']);
        $this->customer = Customer::factory()->create(['shop_id' => $this->shop->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app()->setLocale($this->originalLocale);
        TenantContext::reset();

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function roleMatrix(): array
    {
        return [
            'udhar view only user is allowed on every statement route without customers view' => ['udhar.view', 'allow'],
            'customers view only user is allowed on every statement route without udhar view' => ['customers.view', 'allow'],
            'user with neither udhar view nor customers view gets forbidden with no body leak' => ['none', 'forbid'],
            'guest is redirected to login on every statement route' => ['guest', 'redirect'],
        ];
    }

    #[DataProvider('roleMatrix')]
    public function test_statement_route_role_matrix(string $permission, string $expected): void
    {
        $this->entryAtLocal('2026-12-10 10:00:00', debit: '987.65', notes: 'SECRET-LEDGER-NOTE');

        $user = $permission === 'guest' ? null : $this->memberWith($permission === 'none' ? [] : [$permission]);

        if ($permission === 'udhar.view') {
            $membership = ShopUser::query()
                ->where('shop_id', $this->shop->id)
                ->where('user_id', $user->id)
                ->firstOrFail();
            $role = Role::findOrFail($membership->role_id);

            $this->assertTrue($role->hasPermission('udhar.view'));
            $this->assertFalse($role->hasPermission('customers.view'));
        }

        foreach (self::ROUTES as $routeName) {
            $request = $user === null
                ? $this->get(route($routeName, $this->customer))
                : $this->actingAs($user)
                    ->withSession(['current_shop_id' => $this->shop->id])
                    ->get(route($routeName, $this->customer));

            if ($expected === 'allow') {
                $request->assertOk();
            } elseif ($expected === 'forbid') {
                $request->assertForbidden();
                $request->assertDontSee($this->customer->name, false);
                $request->assertDontSee($this->customer->phone, false);
                $request->assertDontSee('SECRET-LEDGER-NOTE', false);
                $request->assertDontSee('987.65', false);
                $request->assertDontSee(__('udhar.statement_title'), false);
            } else {
                $request->assertRedirect(route('login'));
            }
        }
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function invalidRangeProvider(): array
    {
        return [
            'future to date returns a validation error' => [['from' => '2026-12-01', 'to' => '2099-12-31'], 'to'],
            'range longer than 366 days returns a validation error' => [['from' => '2025-01-01', 'to' => '2026-12-10'], 'to'],
            'bad date format returns a validation error' => [['from' => '10-12-2026', 'to' => '2026-12-10'], 'from'],
            'from after to returns a validation error' => [['from' => '2026-12-20', 'to' => '2026-12-10'], 'to'],
        ];
    }

    #[DataProvider('invalidRangeProvider')]
    public function test_statement_validation_rejects_invalid_ranges_without_server_error(array $params, string $field): void
    {
        $response = $this->actingAs($this->owner)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get(route('customers.statement', ['customer' => $this->customer] + $params));

        $response->assertStatus(302);
        $response->assertSessionHasErrors($field);
    }

    public function test_invalid_html_statement_ranges_redirect_to_the_form_with_errors_and_input(): void
    {
        $params = ['from' => '2026-12-20', 'to' => '2026-12-10'];
        $formUrl = route('customers.statement', ['customer' => $this->customer]);

        foreach (['customers.statement', 'customers.statement.print'] as $routeName) {
            $response = $this->actingAs($this->owner)
                ->withSession(['current_shop_id' => $this->shop->id])
                ->get(route($routeName, ['customer' => $this->customer] + $params));

            $response->assertRedirect($formUrl);
            $response->assertSessionHasErrors('to');
            $response->assertSessionHas('error');
            $response->assertSessionHas('_old_input.from', $params['from']);
            $response->assertSessionHas('_old_input.to', $params['to']);
        }
    }

    public function test_invalid_csv_statement_range_still_returns_unprocessable_json(): void
    {
        $this->actingAs($this->owner)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->getJson(route('customers.statement.csv', [
                'customer' => $this->customer,
                'from' => '2026-12-20',
                'to' => '2026-12-10',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_statement_defaults_to_current_shop_local_month_when_no_params_are_given(): void
    {
        $response = $this->actingAs($this->owner)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get(route('customers.statement', $this->customer));

        $response->assertOk();
        $response->assertSessionHasNoErrors();
        $response->assertSee('value="2026-12-01"', false);
        $response->assertSee('value="2026-12-15"', false);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function xssPayloadProvider(): array
    {
        return [
            'script tag' => ['<script>alert(1)</script>'],
            'attribute breakout image' => ['"><img src=x onerror=alert(1)>'],
        ];
    }

    #[DataProvider('xssPayloadProvider')]
    public function test_statement_page_and_print_escape_customer_name_and_ledger_notes(string $payload): void
    {
        $this->customer->update(['name' => $payload]);
        $this->entryAtLocal('2026-12-10 10:00:00', debit: '1.00', notes: $payload);

        foreach (['customers.statement', 'customers.statement.print'] as $routeName) {
            $response = $this->actingAs($this->owner)
                ->withSession(['current_shop_id' => $this->shop->id])
                ->get(route($routeName, [
                    'customer' => $this->customer,
                    'from' => '2026-12-10',
                    'to' => '2026-12-10',
                ]));

            $response->assertOk();
            $response->assertDontSee($payload, false);
            $response->assertSee(e($payload), false);
        }
    }

    public function test_visiting_statement_routes_does_not_write_ledger_sales_payments_or_change_balance(): void
    {
        $this->entryAtLocal('2026-12-10 10:00:00', debit: '50.00');

        $before = $this->readOnlySnapshot();

        foreach (self::ROUTES as $routeName) {
            $this->actingAs($this->owner)
                ->withSession(['current_shop_id' => $this->shop->id])
                ->get(route($routeName, [
                    'customer' => $this->customer,
                    'from' => '2026-12-10',
                    'to' => '2026-12-10',
                ]))
                ->assertOk();
        }

        $this->assertSame($before, $this->readOnlySnapshot());
    }

    public function test_page_and_print_render_in_nepali_without_raw_keys_or_mojibake(): void
    {
        app()->setLocale('ne');
        $this->entryAtLocal('2026-12-10 10:00:00', debit: '10.00');

        foreach (['customers.statement', 'customers.statement.print'] as $routeName) {
            $content = $this->actingAs($this->owner)
                ->withSession(['current_shop_id' => $this->shop->id])
                ->get(route($routeName, [
                    'customer' => $this->customer,
                    'from' => '2026-12-10',
                    'to' => '2026-12-10',
                ]))
                ->assertOk()
                ->getContent();

            $this->assertStringContainsString('ग्राहक खाता विवरण', $content);
            $this->assertStringContainsString('सुरु मौज्दात', $content);
            $this->assertStringNotContainsString('udhar.', $content);
            $this->assertStringNotContainsString('customers.', $content);
            $this->assertStringNotContainsString('à¤', $content);
            $this->assertTrue(mb_check_encoding($content, 'UTF-8'));
        }
    }

    public function test_csv_filename_is_safe_and_audit_payload_has_no_phone_or_amounts(): void
    {
        $this->customer->update([
            'name' => 'Odd "Customer" / नाम',
            'phone' => '9801234567',
        ]);
        $this->entryAtLocal('2026-12-10 10:00:00', debit: '123.45', notes: 'audit-check');

        $response = $this->actingAs($this->owner)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get(route('customers.statement.csv', [
                'customer' => $this->customer,
                'from' => '2026-12-10',
                'to' => '2026-12-10',
            ]));

        $expectedName = 'customer-statement-'.$this->customer->id.'-2026-12-10-to-2026-12-10.csv';
        $response->assertOk();
        $response->assertDownload($expectedName);

        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringNotContainsString('Odd', $disposition);
        $this->assertStringNotContainsString('नाम', $disposition);
        $this->assertStringNotContainsString('/', $disposition);

        $audit = AuditLog::query()
            ->where('event', 'customer_statement_exported')
            ->where('auditable_id', $this->customer->id)
            ->firstOrFail();

        $payload = json_encode($audit->new_values, JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('9801234567', $payload);
        $this->assertStringNotContainsString('123.45', $payload);
        $this->assertEqualsCanonicalizing(['from', 'to', 'format', 'row_count'], array_keys($audit->new_values));
    }

    public function test_csv_for_another_shops_customer_returns_not_found(): void
    {
        $otherShop = Shop::factory()->create(['timezone' => 'Asia/Kathmandu']);
        $foreignCustomer = TenantContext::runAs(
            $otherShop,
            fn (): Customer => Customer::factory()->create(['shop_id' => $otherShop->id]),
        );

        $this->actingAs($this->owner)
            ->withSession(['current_shop_id' => $this->shop->id])
            ->get(route('customers.statement.csv', $foreignCustomer))
            ->assertNotFound();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function memberWith(array $permissions): User
    {
        $role = Role::factory()->create([
            'shop_id' => $this->shop->id,
            'name' => 'Statement matrix '.str_replace('.', ' ', implode('-', $permissions ?: ['none'])),
        ]);

        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::where('name', $permission)->firstOrFail());
        }

        $user = User::factory()->create();
        ShopUser::factory()->create([
            'shop_id' => $this->shop->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'status' => 'active',
        ]);

        return $user;
    }

    /**
     * @return array<string, int|string>
     */
    private function readOnlySnapshot(): array
    {
        return [
            'ledger' => DB::table('customer_ledger_entries')->count(),
            'sales' => DB::table('sales')->count(),
            'payments' => DB::table('payments')->count(),
            'balance' => $this->customer->ledgerBalance(),
        ];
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
        $createdAt = Carbon::parse($localDateTime, $this->shop->timezone)->utc();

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
