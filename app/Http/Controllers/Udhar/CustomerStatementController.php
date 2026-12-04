<?php

declare(strict_types=1);

namespace App\Http\Controllers\Udhar;

use App\Exceptions\CustomerStatementException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Udhar\CustomerStatementRequest;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Services\Udhar\CustomerStatementService;
use App\Support\AuditTrail;
use App\Tenancy\TenantContext;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class CustomerStatementController extends Controller
{
    public function __construct(
        private readonly CustomerStatementService $statementService,
    ) {}

    public function show(CustomerStatementRequest $request, Customer $customer): View
    {
        $this->authorize('viewAny', CustomerLedgerEntry::class);

        $statement = $this->generateStatement(
            $customer,
            $request->input('from'),
            $request->input('to'),
        );

        return view('customers.statement', array_merge($statement, [
            'customer' => $customer,
            'shop' => TenantContext::shop(),
        ]));
    }

    public function print(CustomerStatementRequest $request, Customer $customer): View
    {
        $this->authorize('viewAny', CustomerLedgerEntry::class);

        $statement = $this->generateStatement(
            $customer,
            $request->input('from'),
            $request->input('to'),
        );

        $shop = TenantContext::shop();

        return view('customers.statement-print', array_merge($statement, [
            'customer' => $customer,
            'shop' => $shop,
            'generated_at' => now()->setTimezone($shop->timezone ?: 'Asia/Kathmandu'),
        ]));
    }

    public function csv(CustomerStatementRequest $request, Customer $customer): StreamedResponse
    {
        $this->authorize('viewAny', CustomerLedgerEntry::class);

        $statement = $this->generateStatement(
            $customer,
            $request->input('from'),
            $request->input('to'),
        );

        AuditTrail::record($customer, auth()->id(), 'customer_statement_exported', null, [
            'from' => $statement['from_date'],
            'to' => $statement['to_date'],
            'format' => 'csv',
            'row_count' => $statement['row_count'],
        ]);

        $filename = 'customer-statement-'.$customer->getKey().'-'.$statement['from_date'].'-to-'.$statement['to_date'].'.csv';

        return response()->streamDownload(function () use ($customer, $statement): void {
            $output = fopen('php://output', 'wb');

            fwrite($output, "\xEF\xBB\xBF");

            fputcsv($output, [__('udhar.statement_title')]);
            fputcsv($output, [__('udhar.customer_details'), $this->csvText($customer->name)]);
            fputcsv($output, [__('udhar.phone'), $this->csvText($customer->phone)]);
            fputcsv($output, [__('udhar.statement_period'), $statement['from_date'].' - '.$statement['to_date']]);
            fputcsv($output, [__('udhar.statement_opening_balance'), $statement['opening_balance']]);
            fputcsv($output, []);
            fputcsv($output, [
                __('udhar.date'),
                __('udhar.entry_type'),
                __('udhar.reference'),
                __('udhar.debit'),
                __('udhar.credit'),
                __('udhar.statement_running_balance'),
                __('udhar.notes'),
            ]);

            foreach ($statement['rows'] as $row) {
                fputcsv($output, [
                    $row['date'],
                    __($row['type_key']),
                    $this->csvText($row['reference']),
                    $row['debit'],
                    $row['credit'],
                    $row['balance'],
                    $this->csvText($row['notes']),
                ]);
            }

            fputcsv($output, []);
            fputcsv($output, [
                __('udhar.statement_total'),
                '',
                '',
                $statement['period_debit'],
                $statement['period_credit'],
                $statement['closing_balance'],
                '',
            ]);

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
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
    private function generateStatement(Customer $customer, ?string $from, ?string $to): array
    {
        try {
            return $this->statementService->generate($customer, $from, $to);
        } catch (CustomerStatementException $e) {
            abort(422, $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            abort(500, __('common.error_generic'));
        }
    }

    private function csvText(?string $value): string
    {
        $value = (string) $value;
        $trimmed = ltrim($value);
        $first = $trimmed !== '' ? $trimmed[0] : '';

        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
