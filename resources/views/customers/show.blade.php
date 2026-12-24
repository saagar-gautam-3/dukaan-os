@extends('layouts.app')

@section('title', $customer->name)

@section('content')
<div class="container-fluid py-3">
    <!-- Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('customers.index') }}" class="btn btn-outline-secondary btn-sm" aria-label="{{ __('common.back') }}" title="{{ __('common.back') }}">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
            </a>
            <div>
                <h1 class="h3 fw-bold mb-0">{{ $customer->name }}</h1>
                <small class="text-muted">{{ __('ui.customer_since', ['date' => format_shop_datetime($customer->created_at, null, 'M Y')]) }}</small>
            </div>
        </div>
        <div class="action-row d-flex gap-2">
            @canRoute('customers.statement', $customer)
            <a href="{{ route('customers.statement', $customer) }}" class="btn btn-outline-primary">
                <i class="bi bi-file-earmark-text me-1"></i> {{ __('udhar.statement') }}
            </a>
            @endCanRoute
            @canRoute('udhar.collect', $customer)
            <a href="{{ route('udhar.collect', $customer) }}" class="btn btn-success">
                <i class="bi bi-cash-stack me-1"></i> {{ __('udhar.collect_payment') }}
            </a>
            @endCanRoute
            @canRoute('udhar.reminders.send', $customer)
            @php
                $lastReminder = $customer->reminderLogs()->where('status', 'opened')->latest()->first();
                $canRemind = $customer->phone && \App\Support\NepaliPhone::isValidMobile($customer->phone)
                    && \App\Support\Money::compare((string) $customer->balance, '0', 2) > 0;
            @endphp
            <form method="POST" action="{{ route('udhar.reminders.send', $customer) }}" class="d-inline" target="_blank">
                @csrf
                <button type="submit" class="btn btn-outline-success" @disabled(!$canRemind) title="{{ __('udhar.send_reminder') }}">
                    <i class="bi bi-whatsapp me-1"></i> {{ __('udhar.send_reminder') }}
                </button>
            </form>
            @if($lastReminder)
                <small class="text-muted d-block">{{ __('udhar.last_reminded', ['time' => $lastReminder->created_at->diffForHumans()]) }}</small>
                @if($lastReminder->created_at->gt(now()->subDay()))
                    <span class="badge bg-info">{{ __('udhar.reminded_recently') }}</span>
                @endif
            @endif
            @endCanRoute
            @canRoute('customers.edit', $customer)
            <a href="{{ route('customers.edit', $customer) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil me-1"></i> {{ __('common.edit') }}
            </a>
            @endCanRoute
        </div>
    </div>

    @if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    <div class="row g-4">
        <!-- Left Sidebar: Details & Balance -->
        <div class="col-lg-4">
            <!-- Balance & Credit Limit Card -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-bottom p-3">
                    <h5 class="mb-0 fw-bold">{{ __('udhar.balance') }}</h5>
                </div>
                <div class="card-body p-3">
                    <div class="p-3 {{ \App\Support\Money::compare($balance, '0', 2) > 0 ? 'bg-danger-subtle' : 'bg-success-subtle' }} rounded text-center mb-3">
                        <small class="text-muted text-uppercase fw-semibold d-block mb-1">{{ __('udhar.total_outstanding') }}</small>
                        <div class="h3 fw-bold {{ \App\Support\Money::compare($balance, '0', 2) > 0 ? 'text-danger' : 'text-success' }} mb-0">
                            @npr($balance)
                        </div>
                    </div>

                    @if(\App\Support\Money::compare((string) $customer->credit_limit, '0', 2) > 0)
                    <div class="border rounded p-3 mb-2">
                        <div class="d-flex justify-content-between gap-2 mb-1">
                            <small class="text-muted">{{ __('udhar.credit_limit') }}:</small>
                            <span class="fw-bold amount-nowrap text-end">@npr($customer->credit_limit)</span>
                        </div>
                        <div class="d-flex justify-content-between gap-2 mb-2">
                            <small class="text-muted">{{ __('udhar.credit_headroom') }}:</small>
                            <span class="fw-semibold amount-nowrap text-end {{ \App\Support\Money::compare($headroom, '0', 2) < 0 ? 'text-danger' : 'text-success' }}">
                                @npr($headroom)
                            </span>
                        </div>
                        @if(\App\Support\Money::compare($headroom, '0', 2) <= 0)
                            <div class="badge bg-danger w-100 py-2">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i> {{ __('udhar.credit_limit_exceeded_notice') }}
                            </div>
                        @endif
                    </div>
                    @endif
                </div>
            </div>

            <!-- Contact Details Card -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-bottom p-3">
                    <h5 class="mb-0 fw-bold">{{ __('udhar.customer_details') }}</h5>
                </div>
                <div class="card-body p-3">
                    <div class="mb-2">
                        <small class="text-muted d-block">{{ __('sales.phone') }}</small>
                        <span class="fw-semibold">{{ $customer->phone ?: __('ui.not_provided') }}</span>
                    </div>
                    <div class="mb-2">
                        <small class="text-muted d-block">{{ __('ui.customer_email') }}</small>
                        <span>{{ $customer->email ?: __('ui.not_provided') }}</span>
                    </div>
                    <div class="mb-2">
                        <small class="text-muted d-block">{{ __('sales.address') }}</small>
                        <span>{{ $customer->address ?: __('ui.not_provided') }}</span>
                    </div>
                    <div class="mb-0">
                        <small class="text-muted d-block">{{ __('ui.customer_pan_vat') }}</small>
                        <span>{{ $customer->pan_no ?: __('ui.not_provided') }}</span>
                    </div>
                </div>
            </div>

            <!-- Reminder Logs Card -->
            @if(isset($reminderLogs) && $reminderLogs->isNotEmpty())
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-bottom p-3">
                    <h6 class="mb-0 fw-bold">
                        <i class="bi bi-bell text-warning me-1"></i>{{ __('ui.reminder_history') }}
                    </h6>
                </div>
                <div class="list-group list-group-flush small">
                    @foreach($reminderLogs as $log)
                    <div class="list-group-item p-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="badge bg-secondary">{{ strtoupper($log->channel) }}</span>
                            <small class="text-muted">{{ $log->created_at->diffForHumans() }}</small>
                        </div>
                        <div class="text-muted mb-1">
                            {{ __('ui.to') }} <span class="fw-semibold">{{ $log->phone_masked }}</span>
                        </div>
                        <div class="fst-italic text-secondary">
                            "{{ $log->message_preview }}"
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        <!-- Main Content: Tabs / Sections -->
        <div class="col-lg-8">
            <!-- Open Invoices -->
            @canRoute('sales.index')
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-bottom p-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold">
                        <i class="bi bi-file-earmark-text text-primary me-2"></i>{{ __('udhar.open_invoices') }}
                    </h5>
                    @if(isset($openSales) && $openSales->isNotEmpty())
                    <span class="badge bg-danger">{{ $openSales->count() }} {{ __('ui.unpaid_partial') }}</span>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('udhar.invoice_number') }}</th>
                                <th>{{ __('udhar.due_date') }}</th>
                                <th class="text-end">{{ __('udhar.original_total') }}</th>
                                <th class="text-end">{{ __('udhar.paid_total') }}</th>
                                <th class="text-end">{{ __('udhar.remaining_due') }}</th>
                                <th class="text-end">{{ __('udhar.action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($openSales as $sale)
                            @php $due = $sale->dueAmount(); @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('sales.show', $sale) }}" class="fw-bold text-decoration-none">
                                        {{ $sale->invoice_no ?? __('sales.draft_invoice', ['id' => $sale->id]) }}
                                    </a>
                                </td>
                                <td>
                                    @if($sale->due_date)
                                        <span class="{{ $sale->due_date < now()->toDateString() ? 'text-danger fw-bold' : '' }}">
                                            {{ $sale->due_date }}
                                        </span>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif
                                </td>
                                <td class="text-end">@npr($sale->grand_total)</td>
                                <td class="text-end text-success">@npr($sale->paid_total)</td>
                                <td class="text-end fw-bold text-danger">@npr($due)</td>
                                <td class="text-end">
                                    <a href="{{ route('sales.show', $sale) }}" class="btn btn-sm btn-outline-secondary" aria-label="{{ __('ui.view_bill') }}" title="{{ __('ui.view_bill') }}">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </a>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    <i class="bi bi-check-circle text-success me-1"></i>{{ __('udhar.no_open_invoices') }}
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @endCanRoute

            <!-- Ledger History (Append-only source of truth) -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-bottom p-3 d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="mb-0 fw-bold">
                            <i class="bi bi-journal-bookmark text-success me-2"></i>{{ __('udhar.ledger_history') }}
                        </h5>
                        <small class="text-muted">{{ __('ui.immutable_ledger') }}</small>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('udhar.date') }}</th>
                                <th>{{ __('udhar.entry_type') }}</th>
                                <th>{{ __('udhar.reference') }}</th>
                                <th class="text-end text-danger">{{ __('udhar.debit') }}</th>
                                <th class="text-end text-success">{{ __('udhar.credit') }}</th>
                                <th>{{ __('udhar.notes') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($ledgerEntries as $entry)
                            <tr>
                                <td>
                                    <small>{{ format_shop_datetime($entry->created_at, null) }}</small>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        {{ $entry->entry_type->label() }}
                                    </span>
                                </td>
                                <td>
                                    @if($entry->reference_type && $entry->reference_id)
                                        <span class="small text-muted">{{ $entry->reference_type }} #{{ $entry->reference_id }}</span>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if(\App\Support\Money::compare((string) $entry->debit, '0', 2) > 0)
                                        <span class="text-danger fw-bold">@npr($entry->debit)</span>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if(\App\Support\Money::compare((string) $entry->credit, '0', 2) > 0)
                                        <span class="text-success fw-bold">@npr($entry->credit)</span>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif
                                </td>
                                <td>
                                    <small class="text-muted">{{ $entry->notes ?: '-' }}</small>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    {{ __('udhar.no_ledger_entries') }}
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if(isset($ledgerEntries) && $ledgerEntries->hasPages())
                <div class="card-footer bg-white border-top p-3">
                    {{ $ledgerEntries->links() }}
                </div>
                @endif
            </div>

            <!-- Recent Sales History -->
            @canRoute('sales.index')
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-bottom p-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold">{{ __('ui.recent_bills') }}</h5>
                    @canRoute('pos')
                    <a href="{{ route('pos') }}" class="btn btn-sm btn-primary">
                        <i class="bi bi-plus-lg me-1"></i>{{ __('ui.new_bill') }}
                    </a>
                    @endCanRoute
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('ui.invoice') }}</th>
                                <th>{{ __('ui.date') }}</th>
                                <th class="text-end">{{ __('ui.total') }}</th>
                                <th class="text-end">{{ __('ui.paid') }}</th>
                                <th class="text-end">{{ __('ui.due') }}</th>
                                <th class="text-center">{{ __('ui.status') }}</th>
                                <th class="text-end">{{ __('ui.action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($customer->sales as $sale)
                            <tr>
                                <td>
                                    <a href="{{ route('sales.show', $sale) }}" class="fw-bold text-decoration-none">
                                        {{ $sale->invoice_no ?? __('sales.draft_invoice', ['id' => $sale->id]) }}
                                    </a>
                                </td>
                                <td>{{ format_shop_datetime($sale->created_at, null, 'Y-m-d') }}</td>
                                <td class="text-end fw-bold">@npr($sale->grand_total)</td>
                                <td class="text-end text-success">@npr($sale->paid_total)</td>
                                <td class="text-end">
                                    @php $due = $sale->dueAmount(); @endphp
                                    @if(\App\Support\Money::compare((string) $due, '0', 2) > 0)
                                        <span class="text-danger fw-bold">@npr($due)</span>
                                    @else
                                        <span class="text-muted">{{ __('ui.currency_symbol') }} 0.00</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-{{ $sale->isPosted() ? 'success' : 'warning' }}-subtle text-{{ $sale->isPosted() ? 'success' : 'warning' }} border">
                                        {{ $sale->status->value }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('sales.show', $sale) }}" class="btn btn-sm btn-outline-secondary" aria-label="{{ __('ui.view_bill') }}" title="{{ __('ui.view_bill') }}">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </a>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                {{ __('ui.no_customer_sales') }}
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @endCanRoute
        </div>
    </div>
</div>
@endsection

