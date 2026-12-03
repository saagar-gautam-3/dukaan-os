@extends('layouts.app')

@section('title', __('reports.profit_report'))

@php
    $showStockTakeRows = \App\Support\Money::compare($summary['stock_take_loss'], '0', 2) !== 0
        || \App\Support\Money::compare($summary['stock_take_gain'], '0', 2) !== 0;
@endphp

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <h1 class="h3 fw-bold mb-0"><i class="bi bi-graph-up-arrow me-2"></i>{{ __('reports.profit_report') }}</h1>
        @canRoute('reports.daily-summary')
        <a href="{{ route('reports.daily-summary') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-speedometer2 me-1"></i> {{ __('daily.title') }}
        </a>
        @endCanRoute
        @canRoute('reports.profit.export')
        <a href="{{ route('reports.profit.export', request()->query()) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-download me-1"></i> {{ __('reports.export_csv') }}
        </a>
        @endCanRoute
    </div>

    {{-- Date Filters --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">{{ __('reports.period_label') }}</label>
                    <select name="range" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="today" @selected(request('range','today')==='today')>{{ __('reports.today') }}</option>
                        <option value="this_week" @selected(request('range')==='this_week')>{{ __('reports.this_week') }}</option>
                        <option value="this_month" @selected(request('range')==='this_month')>{{ __('reports.this_month') }}</option>
                        <option value="custom" @selected(request('range')==='custom')>{{ __('reports.custom') }}</option>
                    </select>
                </div>
                @if(request('range') === 'custom')
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">{{ __('reports.from') }}</label>
                    <input type="date" name="custom_from" class="form-control form-control-sm" value="{{ request('custom_from') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">{{ __('reports.to') }}</label>
                    <input type="date" name="custom_to" class="form-control form-control-sm" value="{{ request('custom_to') }}">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-funnel me-1"></i> {{ __('reports.apply') }}</button>
                </div>
                @endif
            </form>
        </div>
    </div>

    {{-- Summary Cards --}}
    <div class="row g-3 mb-4">
        @php
        $cards = [
            ['label' => __('reports.gross_sales'),   'value' => $summary['gross_sales'],   'icon' => 'cart-check',      'color' => 'primary'],
            ['label' => __('reports.net_sales'),     'value' => $summary['net_sales'],     'icon' => 'receipt',         'color' => 'info'],
            ['label' => __('reports.cogs'),          'value' => $summary['cogs'],          'icon' => 'box-seam',        'color' => 'secondary'],
            ['label' => __('reports.gross_profit'),  'value' => $summary['gross_profit'],  'icon' => 'graph-up',        'color' => 'success'],
            ['label' => __('reports.operating_expenses'), 'value' => $summary['total_expenses'], 'icon' => 'wallet2',  'color' => 'warning'],
            ['label' => __('reports.net_profit'),    'value' => $summary['net_profit_after_stock_take'], 'icon' => 'graph-up-arrow', 'color' => $summary['net_profit_after_stock_take'] >= 0 ? 'success' : 'danger'],
            ['label' => __('reports.cash_received'), 'value' => $summary['cash_received'], 'icon' => 'cash-coin',       'color' => 'teal'],
            ['label' => __('reports.outstanding'),   'value' => $summary['outstanding'],   'icon' => 'hourglass-split', 'color' => 'danger'],
        ];
        @endphp
        @foreach($cards as $card)
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted small">{{ $card['label'] }}</div>
                            <div class="h4 fw-bold text-{{ $card['color'] }} mt-1 mb-0">
                                @npr($card['value'])
                            </div>
                        </div>
                        <i class="bi bi-{{ $card['icon'] }} fs-3 text-{{ $card['color'] }} opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    {{-- Detail Table --}}
    <div class="card border-0 shadow-sm" style="max-width:500px">
        <div class="card-header bg-white fw-semibold">{{ __('reports.profit_report') }} — {{ $summary['sale_count'] }} {{ __('reports.sale_count') }}</div>
        <div class="table-responsive">
        <table class="table mb-0">
            <tbody>
                @php
                    $detailRows = [
                        [__('reports.profit_detail_rows.gross_sales'), $summary['gross_sales'], false],
                        [__('reports.profit_detail_rows.tax_collected'), $summary['tax_total'], false],
                        [__('reports.profit_detail_rows.returns'), $summary['return_total'], true],
                        [__('reports.profit_detail_rows.net_sales'), $summary['net_sales'], false],
                        [__('reports.profit_detail_rows.cogs'), $summary['cogs'], true],
                        [__('reports.profit_detail_rows.gross_profit'), $summary['gross_profit'], false],
                        [__('reports.profit_detail_rows.operating_expenses'), $summary['total_expenses'], true],
                    ];

                    if ($showStockTakeRows) {
                        $detailRows[] = [__('reports.profit_detail_rows.stock_take_loss'), $summary['stock_take_loss'], true];
                        $detailRows[] = [__('reports.profit_detail_rows.stock_take_gain'), $summary['stock_take_gain'], false];
                    }

                    $detailRows[] = [__('reports.profit_detail_rows.net_profit'), $summary['net_profit_after_stock_take'], false];
                @endphp
                @foreach($detailRows as [$label, $val, $isParen])
                <tr>
                    <td class="text-muted">{{ $label }}</td>
                    <td class="text-end fw-semibold">
                        @if($isParen)
                            (@npr($val))
                        @else
                            @npr($val)
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </div>
</div>
@endsection

