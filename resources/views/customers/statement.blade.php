@extends('layouts.app')

@section('title', __('udhar.statement_title').' - '.$customer->name)

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('customers.show', $customer) }}" class="btn btn-outline-secondary btn-sm" aria-label="{{ __('common.back') }}">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div>
                <h1 class="h3 fw-bold mb-0">{{ __('udhar.statement_title') }}</h1>
                <small class="text-muted">
                    {{ $customer->name }}
                    @if($customer->phone)
                        · {{ $customer->phone }}
                    @endif
                </small>
            </div>
        </div>
        <div class="action-row d-flex flex-wrap gap-2">
            <a href="{{ route('customers.statement.print', ['customer' => $customer, 'from' => $from_date, 'to' => $to_date]) }}" target="_blank" rel="noopener" class="btn btn-outline-primary">
                <i class="bi bi-printer me-1"></i> {{ __('udhar.statement_print') }}
            </a>
            <a href="{{ route('customers.statement.csv', ['customer' => $customer, 'from' => $from_date, 'to' => $to_date]) }}" class="btn btn-outline-success">
                <i class="bi bi-download me-1"></i> {{ __('udhar.statement_download_csv') }}
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-3">
            <form method="GET" action="{{ route('customers.statement', $customer) }}" class="row g-2 align-items-end">
                <div class="col-12 col-sm-6 col-md-3">
                    <label for="from" class="form-label fw-semibold">{{ __('udhar.statement_from') }}</label>
                    <input type="date" id="from" name="from" value="{{ old('from', $from_date) }}" class="form-control @error('from') is-invalid @enderror">
                    @error('from')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-12 col-sm-6 col-md-3">
                    <label for="to" class="form-label fw-semibold">{{ __('udhar.statement_to') }}</label>
                    <input type="date" id="to" name="to" value="{{ old('to', $to_date) }}" class="form-control @error('to') is-invalid @enderror">
                    @error('to')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-12 col-md-auto">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-search me-1"></i>{{ __('udhar.statement_apply') }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                    <small class="text-muted text-uppercase fw-semibold d-block mb-1">{{ __('udhar.statement_opening_balance') }}</small>
                    <div class="h5 fw-bold mb-0">@npr($opening_balance)</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                    <small class="text-muted text-uppercase fw-semibold d-block mb-1">{{ __('udhar.statement_period_debit') }}</small>
                    <div class="h5 fw-bold text-danger mb-0">@npr($period_debit)</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                    <small class="text-muted text-uppercase fw-semibold d-block mb-1">{{ __('udhar.statement_period_credit') }}</small>
                    <div class="h5 fw-bold text-success mb-0">@npr($period_credit)</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                    <small class="text-muted text-uppercase fw-semibold d-block mb-1">{{ __('udhar.statement_closing_balance') }}</small>
                    <div class="h5 fw-bold mb-0 {{ \App\Support\Money::compare($closing_balance, '0', 2) > 0 ? 'text-danger' : 'text-success' }}">
                        @npr($closing_balance)
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h5 class="mb-0 fw-bold">
                    <i class="bi bi-journal-bookmark text-success me-2"></i>{{ __('udhar.ledger_history') }}
                </h5>
                <small class="text-muted">{{ $from_date }} — {{ $to_date }}</small>
            </div>
            <span class="badge bg-light text-dark border">{{ $row_count }} {{ __('udhar.statement_total') }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 statement-table">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('udhar.date') }}</th>
                        <th>{{ __('udhar.entry_type') }}</th>
                        <th>{{ __('udhar.reference') }}</th>
                        <th class="text-end text-danger">{{ __('udhar.debit') }}</th>
                        <th class="text-end text-success">{{ __('udhar.credit') }}</th>
                        <th class="text-end">{{ __('udhar.statement_running_balance') }}</th>
                        <th>{{ __('udhar.notes') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td data-label="{{ __('udhar.date') }}">
                                <small>{{ $row['date'] }}</small>
                            </td>
                            <td data-label="{{ __('udhar.entry_type') }}">
                                <span class="badge bg-light text-dark border">{{ __($row['type_key']) }}</span>
                            </td>
                            <td data-label="{{ __('udhar.reference') }}">
                                @if($row['reference'])
                                    <span class="small text-muted">{{ $row['reference'] }}</span>
                                @else
                                    <span class="text-muted small">-</span>
                                @endif
                            </td>
                            <td data-label="{{ __('udhar.debit') }}" class="text-end">
                                @if(\App\Support\Money::compare($row['debit'], '0', 2) > 0)
                                    <span class="text-danger fw-bold">@npr($row['debit'])</span>
                                @else
                                    <span class="text-muted small">-</span>
                                @endif
                            </td>
                            <td data-label="{{ __('udhar.credit') }}" class="text-end">
                                @if(\App\Support\Money::compare($row['credit'], '0', 2) > 0)
                                    <span class="text-success fw-bold">@npr($row['credit'])</span>
                                @else
                                    <span class="text-muted small">-</span>
                                @endif
                            </td>
                            <td data-label="{{ __('udhar.statement_running_balance') }}" class="text-end">
                                <span class="fw-semibold {{ \App\Support\Money::compare($row['balance'], '0', 2) > 0 ? 'text-danger' : 'text-success' }}">
                                    @npr($row['balance'])
                                </span>
                            </td>
                            <td data-label="{{ __('udhar.notes') }}" class="statement-notes">
                                <span class="small text-break">{{ $row['notes'] ?: '-' }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4 statement-empty">
                                {{ __('udhar.statement_no_entries') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
    @media (max-width: 575.98px) {
        .statement-table thead {
            display: none;
        }

        .statement-table,
        .statement-table tbody,
        .statement-table tr,
        .statement-table td {
            display: block;
            width: 100%;
        }

        .statement-table tr {
            border-bottom: 1px solid var(--bs-border-color);
            padding: .5rem 0;
        }

        .statement-table tr:last-child {
            border-bottom: 0;
        }

        .statement-table td {
            border: 0;
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            padding: .25rem .75rem;
            text-align: right;
        }

        .statement-table td::before {
            content: attr(data-label);
            color: var(--bs-secondary-color);
            font-weight: 600;
            text-align: left;
        }

        .statement-table td.statement-notes {
            display: block;
            text-align: left;
        }

        .statement-table td.statement-notes::before {
            display: block;
            margin-bottom: .15rem;
        }

        .statement-table td.statement-empty {
            display: block;
            text-align: center;
        }

        .statement-table td.statement-empty::before {
            content: none;
        }
    }
</style>
@endsection
