<?php

declare(strict_types=1);

namespace App\Http\Controllers\Udhar;

use App\Exceptions\CustomerStatementException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Udhar\CustomerStatementRequest;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Services\Udhar\CustomerStatementService;
use App\Tenancy\TenantContext;
use Illuminate\View\View;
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
}
