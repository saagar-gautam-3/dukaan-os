<?php

declare(strict_types=1);

namespace App\Services\Udhar;

use App\Exceptions\CustomerStatementException;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Builds an immutable customer ledger statement for a shop-local date range.
 */
final class CustomerStatementService
{
    public const MAX_ROWS = 5000;

    /**
     * Explicit translation keys for every customer ledger entry type.
     * Never build these with string concatenation.
     */
    private const TYPE_KEYS = [
        'sale_debit' => 'udhar.statement_type_sale_debit',
        'payment_credit' => 'udhar.statement_type_payment_credit',
        'return_credit' => 'udhar.statement_type_return_credit',
        'advance_credit' => 'udhar.statement_type_advance_credit',
        'manual_debit' => 'udhar.statement_type_manual_debit',
        'manual_credit' => 'udhar.statement_type_manual_credit',
    ];

    /**
     * Resolve the requested shop-local dates to UTC boundaries.
     *
     * @return array{from_date: string, to_date: string, from_utc: Carbon, to_exclusive_utc: Carbon, timezone: string}
     */
    public function resolveRange(?string $from = null, ?string $to = null): array
    {
        $shop = TenantContext::shop();
        $timezone = (string) ($shop->timezone ?: 'Asia/Kathmandu');
        $today = Carbon::now($timezone)->startOfDay();

        $fromLocal = $this->parseDate($from, $timezone) ?? $today->copy()->startOfMonth();
        $toLocal = $this->parseDate($to, $timezone) ?? $today->copy();

        if ($fromLocal->greaterThan($toLocal)) {
            throw CustomerStatementException::invalidRange();
        }

        return [
            'from_date' => $fromLocal->toDateString(),
            'to_date' => $toLocal->toDateString(),
            'from_utc' => $fromLocal->copy()->utc(),
            'to_exclusive_utc' => $toLocal->copy()->addDay()->utc(),
            'timezone' => $timezone,
        ];
    }

    /**
     * @return array{
     *     from_date: string,
     *     to_date: string,
     *     opening_balance: string,
     *     period_debit: string,
     *     period_credit: string,
     *     closing_balance: string,
     *     row_count: int,
     *     rows: list<array{id: int, date: string, type_key: string, reference: ?string, notes: ?string, debit: string, credit: string, balance: string}>
     * }
     */
    public function generate(Customer $customer, ?string $from = null, ?string $to = null): array
    {
        $range = $this->resolveRange($from, $to);
        $shopId = (int) TenantContext::shop()->getKey();

        $query = CustomerLedgerEntry::query()
            ->where('shop_id', $shopId)
            ->where('customer_id', $customer->id);

        $openingRow = (clone $query)
            ->where('created_at', '<', $range['from_utc'])
            ->selectRaw('COALESCE(SUM(debit), 0) AS total_debit, COALESCE(SUM(credit), 0) AS total_credit')
            ->first();

        $openingBalance = Money::subtract(
            (string) ($openingRow->total_debit ?? '0'),
            (string) ($openingRow->total_credit ?? '0'),
            2,
        );

        $periodQuery = (clone $query)
            ->where('created_at', '>=', $range['from_utc'])
            ->where('created_at', '<', $range['to_exclusive_utc']);

        if ((clone $periodQuery)->count() > self::MAX_ROWS) {
            throw CustomerStatementException::tooManyRows();
        }

        $entries = (clone $periodQuery)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $runningBalance = $openingBalance;
        $periodDebit = '0.00';
        $periodCredit = '0.00';
        $rows = [];

        foreach ($entries as $entry) {
            $debit = Money::round((string) $entry->debit, 2);
            $credit = Money::round((string) $entry->credit, 2);

            $periodDebit = Money::add($periodDebit, $debit, 2);
            $periodCredit = Money::add($periodCredit, $credit, 2);
            $runningBalance = Money::add($runningBalance, Money::subtract($debit, $credit, 2), 2);

            $reference = $entry->reference_type !== null && $entry->reference_id !== null
                ? $entry->reference_type.' #'.$entry->reference_id
                : null;

            $rows[] = [
                'id' => (int) $entry->getKey(),
                'date' => $entry->created_at->copy()->setTimezone($range['timezone'])->format('Y-m-d H:i'),
                'type_key' => self::TYPE_KEYS[$entry->entry_type->value] ?? 'udhar.statement_type_unknown',
                'reference' => $reference,
                'notes' => $entry->notes,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $runningBalance,
            ];
        }

        $expectedClosing = Money::add($openingBalance, Money::subtract($periodDebit, $periodCredit, 2), 2);

        if (Money::compare($expectedClosing, $runningBalance, 2) !== 0) {
            throw new LogicException('Customer statement totals do not reconcile.');
        }

        return [
            'from_date' => $range['from_date'],
            'to_date' => $range['to_date'],
            'opening_balance' => $openingBalance,
            'period_debit' => $periodDebit,
            'period_credit' => $periodCredit,
            'closing_balance' => $runningBalance,
            'row_count' => count($rows),
            'rows' => $rows,
        ];
    }

    private function parseDate(?string $value, string $timezone): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value, $timezone)->startOfDay();
    }
}
