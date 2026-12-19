<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('udhar.statement_title') }} - {{ $customer->name }}</title>
    @vite(['resources/scss/print.scss'])
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body {
            font-family: 'Noto Sans Devanagari', 'Mukta', Arial, sans-serif;
            background-color: #f8f9fa;
            color: #212529;
            font-size: 13px;
        }
        .statement-box {
            max-width: 900px;
            margin: 20px auto;
            padding: 30px;
            background: #ffffff;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.05);
            border-radius: 8px;
        }
        .statement-title {
            letter-spacing: 1px;
            color: #0d6efd;
        }
        .table-statement th {
            background-color: #f1f5f9;
            font-weight: 600;
            border-bottom: 2px solid #cbd5e1;
        }
        .table-statement td {
            vertical-align: middle;
            border-bottom: 1px solid #e2e8f0;
        }
        @media print {
            @page {
                size: A4;
                margin: 12mm;
            }
            body {
                background: #ffffff;
                margin: 0;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .statement-box {
                max-width: 100%;
                margin: 0;
                padding: 0;
                box-shadow: none;
                border-radius: 0;
            }
            thead {
                display: table-header-group;
            }
            tr {
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="no-print text-center py-3 bg-dark text-white d-flex justify-content-center gap-3">
        <button onclick="window.print()" class="btn btn-primary fw-bold px-4">
            <i class="bi bi-printer me-2"></i> {{ __('udhar.statement_print') }}
        </button>
        <a href="{{ route('customers.statement', ['customer' => $customer, 'from' => $from_date, 'to' => $to_date]) }}" class="btn btn-outline-light">
            {{ __('common.cancel') }}
        </a>
    </div>

    <div class="statement-box">
        <div class="row align-items-start mb-4 pb-3 border-bottom">
            <div class="col-7">
                @php
                    $logoPath = $shop->settings['logo_path'] ?? null;
                @endphp
                @if(is_string($logoPath) && $logoPath !== '' && \Illuminate\Support\Facades\Storage::disk('public')->exists($logoPath))
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($logoPath) }}" alt="{{ $shop->name }}" style="max-height:60px;" class="mb-2">
                @endif
                <h2 class="fw-bold mb-1 text-primary">{{ $shop->name }}</h2>
                @if(!empty($shop->settings['address']))
                    <p class="mb-0 text-muted">{{ $shop->settings['address'] }}</p>
                @endif
                @if(!empty($shop->settings['phone']))
                    <p class="mb-0 text-muted"><i class="bi bi-telephone me-1"></i>{{ $shop->settings['phone'] }}</p>
                @endif
                @if(!empty($shop->settings['pan_number']))
                    <p class="mb-0 fw-semibold text-dark">{{ __('ui.pan_vat_label') }} {{ $shop->settings['pan_number'] }}</p>
                @endif
            </div>
            <div class="col-5 text-end">
                <h4 class="text-uppercase fw-bold statement-title mb-1">{{ __('udhar.statement_title') }}</h4>
                <div class="fw-bold fs-6 text-dark">{{ $customer->name }}</div>
                @if($customer->phone)
                    <div class="text-muted small"><i class="bi bi-telephone me-1"></i>{{ $customer->phone }}</div>
                @endif
                <div class="text-muted small mt-2">
                    {{ __('udhar.statement_period') }}: {{ $from_date }} — {{ $to_date }}
                </div>
            </div>
        </div>

        <table class="table table-sm table-bordered mb-3">
            <thead>
                <tr>
                    <th>{{ __('udhar.statement_opening_balance') }}</th>
                    <th class="text-end">{{ __('udhar.statement_period_debit') }}</th>
                    <th class="text-end">{{ __('udhar.statement_period_credit') }}</th>
                    <th class="text-end">{{ __('udhar.statement_closing_balance') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="fw-semibold">@npr($opening_balance)</td>
                    <td class="text-end text-danger fw-semibold">@npr($period_debit)</td>
                    <td class="text-end text-success fw-semibold">@npr($period_credit)</td>
                    <td class="text-end fw-bold {{ \App\Support\Money::compare($closing_balance, '0', 2) > 0 ? 'text-danger' : 'text-success' }}">
                        @npr($closing_balance)
                    </td>
                </tr>
            </tbody>
        </table>

        <table class="table table-sm table-bordered align-middle table-statement mb-0">
            <thead>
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
                        <td><small>{{ $row['date'] }}</small></td>
                        <td>{{ __($row['type_key']) }}</td>
                        <td><small class="text-muted">{{ $row['reference'] ?: '-' }}</small></td>
                        <td class="text-end">
                            @if(\App\Support\Money::compare($row['debit'], '0', 2) > 0)
                                <span class="text-danger fw-semibold">@npr($row['debit'])</span>
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-end">
                            @if(\App\Support\Money::compare($row['credit'], '0', 2) > 0)
                                <span class="text-success fw-semibold">@npr($row['credit'])</span>
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-end fw-semibold {{ \App\Support\Money::compare($row['balance'], '0', 2) > 0 ? 'text-danger' : 'text-success' }}">
                            @npr($row['balance'])
                        </td>
                        <td><small class="text-break">{{ $row['notes'] ?: '-' }}</small></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">{{ __('udhar.statement_no_entries') }}</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot class="table-light">
                <tr>
                    <th colspan="3" class="text-end">{{ __('udhar.statement_total') }}</th>
                    <th class="text-end">@npr($period_debit)</th>
                    <th class="text-end">@npr($period_credit)</th>
                    <th class="text-end">@npr($closing_balance)</th>
                    <th></th>
                </tr>
            </tfoot>
        </table>

        <footer class="text-muted small mt-3 pt-2 border-top d-flex justify-content-between">
            <span>{{ $shop->name }}</span>
            <span>{{ __('udhar.statement_generated_on') }}: {{ format_shop_datetime($generated_at, null, 'Y-m-d H:i') }}</span>
        </footer>
    </div>
</body>
</html>
