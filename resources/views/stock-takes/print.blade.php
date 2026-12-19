<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $stockTake->take_no }} - {{ $stockTake->shop?->name }}</title>
    @vite(['resources/scss/print.scss'])
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        body { font-family: 'Noto Sans Devanagari', 'Mukta', Arial, sans-serif; font-size: 12px; }
        @media print {
            @page { size: A4; margin: 12mm; }
            .no-print { display: none !important; }
            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
<div class="no-print text-center py-3 bg-dark text-white d-flex justify-content-center gap-3">
    <button onclick="window.print()" class="btn btn-primary fw-bold px-4">{{ __('stock_takes.print') }}</button>
    <a href="{{ route('stock-takes.index') }}" class="btn btn-outline-light">{{ __('common.back') }}</a>
</div>
<div class="container-fluid">
    <div class="text-center mb-3">
        <h4 class="fw-bold mb-0">{{ $stockTake->shop?->name }}</h4>
        <div class="text-muted small">{{ __('stock_takes.variance_report') }}</div>
    </div>

    <div class="row mb-3">
        <div class="col-6">
            <div><strong>{{ __('stock_takes.take_no') }}:</strong> {{ $stockTake->take_no }}</div>
            <div><strong>{{ __('stock_takes.status') }}:</strong> {{ $stockTake->status->label() }}</div>
            <div><strong>{{ __('stock_takes.started_at') }}:</strong> {{ format_shop_datetime($stockTake->started_at, $stockTake->shop?->timezone) }} ({{ $stockTake->startedBy?->name }})</div>
            @if ($stockTake->completed_at)
                <div><strong>{{ __('stock_takes.completed_at') }}:</strong> {{ format_shop_datetime($stockTake->completed_at, $stockTake->shop?->timezone) }} ({{ $stockTake->completedBy?->name }})</div>
            @endif
        </div>
        <div class="col-6 text-end">
            <div><strong>{{ __('stock_takes.counted') }}:</strong> {{ $variance['totals']['counted_items_count'] }} / {{ count($variance['rows']) }}</div>
            <div><strong>{{ __('stock_takes.skipped') }}:</strong> {{ $variance['totals']['skipped_count'] }}</div>
            <div><strong>{{ __('stock_takes.total_gain') }}:</strong> @npr($variance['totals']['total_gain_value'])</div>
            <div><strong>{{ __('stock_takes.total_loss') }}:</strong> @npr($variance['totals']['total_loss_value'])</div>
        </div>
    </div>

    @if ($stockTake->note)
        <div class="mb-3"><strong>{{ __('stock_takes.note') }}:</strong> {{ $stockTake->note }}</div>
    @endif

    <table class="table table-sm table-bordered">
        <thead>
            <tr>
                <th>{{ __('stock_takes.product') }}</th>
                <th class="text-end">{{ __('stock_takes.system_qty') }}</th>
                <th class="text-end">{{ __('stock_takes.counted_qty') }}</th>
                <th class="text-end">{{ __('stock_takes.difference') }}</th>
                <th class="text-end">{{ __('stock_takes.unit_cost') }}</th>
                <th class="text-end">{{ __('stock_takes.variance_value') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($variance['rows'] as $row)
                <tr>
                    <td>{{ $row['product']?->name }}</td>
                    <td class="text-end">@qty($row['system_qty'], 3)</td>
                    <td class="text-end">
                        @if ($row['counted_qty'] === null)
                            {{ __('stock_takes.not_counted') }}
                        @else
                            @qty($row['counted_qty'], 3)
                        @endif
                    </td>
                    <td class="text-end">
                        @if ($row['difference'] === null)
                            {{ __('stock_takes.not_counted') }}
                        @else
                            @php $sign = \App\Support\Money::compare((string) $row['difference'], '0', 3) >= 0 ? '+' : ''; @endphp
                            {{ $sign }}@qty($row['difference'], 3)
                        @endif
                    </td>
                    <td class="text-end">@npr($row['unit_cost'])</td>
                    <td class="text-end">
                        @if ($row['variance_value'] === null)
                            {{ __('stock_takes.not_counted') }}
                        @else
                            @npr($row['variance_value'])
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="row mt-5">
        <div class="col-6 text-center">
            <div class="border-top pt-2">{{ __('stock_takes.signature_counted') }}</div>
        </div>
        <div class="col-6 text-center">
            <div class="border-top pt-2">{{ __('stock_takes.signature_checked') }}</div>
        </div>
    </div>
</div>
</body>
</html>
