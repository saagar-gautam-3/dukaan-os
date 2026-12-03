<?php

declare(strict_types=1);

namespace Tests\Feature\Udhar;

use App\Enums\LedgerEntryType;
use App\Exceptions\CustomerStatementException;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\Shop;
use App\Services\Udhar\CustomerStatementService;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CustomerStatementServiceTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create([
            'timezone' => 'Asia/Kathmandu',
            'settings' => ['allow_negative_stock' => false],
        ]);
        TenantContext::setShop($this->shop);

        $this->customer = Customer::factory()->create(['shop_id' => $this->shop->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        TenantContext::reset();

        parent::tearDown();
    }

    public function test_opening_balance_uses_shop_local_dates_and_excludes_period_rows(): void
    {
        $this->entryAtLocal('2026-12-09 23:59:59', debit: '100.00');
        $this->entryAtLocal('2026-12-10 00:00:00', debit: '5.00');
        $this->entryAtLocal('2026-12-11 00:00:00', debit: '999.00');

        $result = app(CustomerStatementService::class)->generate($this->customer, '2026-12-10', '2026-12-10');

        $this->assertSame('100.00', $result['opening_balance']);
        $this->assertSame('5.00', $result['period_debit']);
        $this->assertSame('0.00', $result['period_credit']);
        $this->assertSame('105.00', $result['closing_balance']);
        $this->assertSame(1, $result['row_count']);
        $this->assertSame('2026-12-10 00:00', $result['rows'][0]['date']);
    }

    public function test_rows_are_chronological_with_a_running_balance_and_explicit_type_keys(): void
    {
        $this->entryAtLocal(
            '2026-12-10 09:00:00',
            debit: '100.00',
            type: LedgerEntryType::SaleDebit,
            referenceType: 'sale',
            referenceId: 1,
            notes: 'Credit sale',
        );
        $this->entryAtLocal(
            '2026-12-10 11:00:00',
            credit: '30.00',
            type: LedgerEntryType::PaymentCredit,
            referenceType: 'payment',
            referenceId: 2,
        );
        $this->entryAtLocal('2026-12-10 11:00:00', debit: '20.00');

        $result = app(CustomerStatementService::class)->generate($this->customer, '2026-12-10', '2026-12-10');

        $this->assertSame(
            ['100.00', '70.00', '90.00'],
            array_column($result['rows'], 'balance'),
        );
        $this->assertSame('udhar.statement_type_sale_debit', $result['rows'][0]['type_key']);
        $this->assertSame('udhar.statement_type_payment_credit', $result['rows'][1]['type_key']);
        $this->assertSame('udhar.statement_type_manual_debit', $result['rows'][2]['type_key']);
        $this->assertSame('sale #1', $result['rows'][0]['reference']);
        $this->assertSame('120.00', $result['period_debit']);
        $this->assertSame('30.00', $result['period_credit']);
        $this->assertSame('90.00', $result['closing_balance']);
    }

    public function test_today_range_closes_at_the_current_outstanding_balance(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'Asia/Kathmandu'));

        $this->entryAtLocal('2026-12-14 10:00:00', debit: '200.00');
        $this->entryAtLocal('2026-12-15 10:00:00', credit: '50.00');

        $result = app(CustomerStatementService::class)->generate($this->customer);

        $this->assertSame('2026-12-01', $result['from_date']);
        $this->assertSame('2026-12-15', $result['to_date']);
        $this->assertSame('150.00', $result['closing_balance']);
        $this->assertSame('150.00', $this->customer->ledgerBalance());
    }

    public function test_range_end_includes_the_entire_shop_local_day_only(): void
    {
        $this->entryAtLocal('2026-12-10 23:59:59', debit: '10.00');
        $this->entryAtLocal('2026-12-11 00:00:00', debit: '20.00');

        $result = app(CustomerStatementService::class)->generate($this->customer, '2026-12-10', '2026-12-10');

        $this->assertSame(1, $result['row_count']);
        $this->assertSame('10.00', $result['closing_balance']);
    }

    public function test_statement_with_more_than_the_row_cap_is_rejected(): void
    {
        $createdAt = Carbon::parse('2026-12-10 12:00:00', 'Asia/Kathmandu')->utc();

        foreach (array_chunk(range(1, CustomerStatementService::MAX_ROWS + 1), 500) as $chunk) {
            DB::table('customer_ledger_entries')->insert(array_map(fn (): array => [
                'shop_id' => $this->shop->id,
                'customer_id' => $this->customer->id,
                'entry_type' => LedgerEntryType::ManualDebit->value,
                'debit' => '1.00',
                'credit' => '0.00',
                'reference_type' => null,
                'reference_id' => null,
                'notes' => null,
                'created_by' => null,
                'created_at' => $createdAt->toDateTimeString(),
                'updated_at' => $createdAt->toDateTimeString(),
            ], $chunk));
        }

        $this->expectException(CustomerStatementException::class);
        $this->expectExceptionMessage(__('udhar.statement_too_many_rows'));

        app(CustomerStatementService::class)->generate($this->customer, '2026-12-10', '2026-12-10');
    }

    public function test_statement_does_not_include_another_shops_entries(): void
    {
        $otherShop = Shop::factory()->create(['timezone' => 'Asia/Kathmandu']);
        TenantContext::runAs($otherShop, function () use ($otherShop): void {
            $otherCustomer = Customer::factory()->create(['shop_id' => $otherShop->id]);

            $this->entryAtLocal(
                '2026-12-10 10:00:00',
                debit: '500.00',
                customer: $otherCustomer,
            );
        });

        $result = app(CustomerStatementService::class)->generate($this->customer, '2026-12-10', '2026-12-10');

        $this->assertSame(0, $result['row_count']);
        $this->assertSame('0.00', $result['opening_balance']);
        $this->assertSame('0.00', $result['closing_balance']);
    }

    private function entryAtLocal(
        string $localDateTime,
        string $debit = '0.00',
        string $credit = '0.00',
        LedgerEntryType $type = LedgerEntryType::ManualDebit,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null,
        ?Customer $customer = null,
    ): CustomerLedgerEntry {
        $createdAt = Carbon::parse($localDateTime, 'Asia/Kathmandu')->utc();

        $entry = new CustomerLedgerEntry([
            'customer_id' => ($customer ?? $this->customer)->id,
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
