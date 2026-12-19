<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $purchaseReturn->return_no }} - {{ $purchase->shop->name }}</title>
    @vite(['resources/scss/print.scss'])
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { font-family: 'Noto Sans Devanagari', 'Mukta', Arial, sans-serif; background:#f8f9fa; color:#212529; font-size:14px; }
        .invoice-box { max-width:800px; margin:20px auto; padding:30px; background:#fff; box-shadow:0 0 15px rgba(0,0,0,.05); border-radius:8px; }
        @media print {
            @page { size:A4; margin:12mm; }
            body { background:#fff; margin:0; padding:0; overflow-x:hidden; }
            .no-print, .navbar, .sidebar, .btn, button { display:none !important; }
            .invoice-box { width:100%; max-width:100%; margin:0; padding:0; overflow:hidden; box-shadow:none; border-radius:0; }
            .table-responsive { overflow:visible !important; }
            table { width:100%; }
        }
    </style>
</head>
<body>
    <div class="no-print text-center py-3 bg-dark text-white d-flex justify-content-center gap-3">
        <button onclick="window.print()" class="btn btn-primary fw-bold px-4"><i class="bi bi-printer me-2"></i> {{ __('purchases.print_return') ?? 'Print' }}</button>
        <a href="{{ route('purchases.show', $purchase) }}" class="btn btn-outline-light">{{ __('common.back') }}</a>
    </div>

    <div class="invoice-box">
        <div class="row align-items-center mb-4 pb-3 border-bottom">
            <div class="col-7">
                @php $logoPath = $purchase->shop->settings['logo_path'] ?? null; @endphp
                @if(is_string($logoPath) && $logoPath !== '' && \Illuminate\Support\Facades\Storage::disk('public')->exists($logoPath))
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($logoPath) }}" alt="{{ $purchase->shop->name }}" style="max-height:60px;" class="mb-2">
                @endif
                <h2 class="fw-bold mb-1 text-primary">{{ $purchase->shop->name }}</h2>
                @if(!empty($purchase->shop->settings['address']))
                    <p class="mb-0 text-muted">{{ $purchase->shop->settings['address'] }}</p>
                @endif
                @if(!empty($purchase->shop->settings['pan_number']))
                    <p class="mb-0 fw-semibold text-dark">{{ __('ui.pan_vat_label') }} {{ $purchase->shop->settings['pan_number'] }}</p>
                @endif
            </div>
            <div class="col-5 text-end">
                <h4 class="text-uppercase fw-bold text-secondary mb-1">{{ __('purchases.return_title') }}</h4>
                <div class="fw-bold fs-6 text-dark">{{ $purchaseReturn->return_no }}</div>
                <div class="text-muted small">{{ __('purchases.purchase_no') }}: {{ $purchase->purchase_no }}</div>
                <div class="text-muted small">{{ __('purchases.return_date') ?? 'Date' }}: {{ format_shop_datetime($purchaseReturn->processed_at, $purchase->shop->timezone, 'Y-m-d') }}</div>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-6">
                <div class="text-uppercase text-muted small fw-bold mb-1">{{ __('purchases.supplier') }}:</div>
                <h5 class="fw-bold mb-1 text-dark">{{ $purchase->supplier->name }}</h5>
            </div>
            <div class="col-6 text-end">
                <div class="text-muted small">{{ __('purchases.returned_by') ?? 'Returned by' }}: {{ $purchaseReturn->processedBy?->name }}</div>
            </div>
        </div>

        <div class="table-responsive mb-4">
            <table class="table table-invoice mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __('purchases.product') }}</th>
                        <th class="text-center">{{ __('purchases.quantity') }}</th>
                        <th class="text-end">{{ __('purchases.unit_cost') }}</th>
                        <th class="text-end">{{ __('purchases.line_total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($purchaseReturn->items as $idx => $item)
                    <tr>
                        <td class="text-muted">{{ $idx + 1 }}</td>
                        <td class="fw-bold text-dark">{{ $item->product->name }}</td>
                        <td class="text-center fw-semibold">{{ $item->quantity }}</td>
                        <td class="text-end">@npr($item->unit_cost)</td>
                        <td class="text-end fw-bold">@npr($item->return_amount)</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="row mb-4">
            <div class="col-6">
                @if($purchaseReturn->reason)
                <div class="p-3 bg-light rounded">
                    <div class="text-uppercase text-muted small fw-bold mb-1">{{ __('purchases.return_reason') }}:</div>
                    <p class="mb-0 small">{{ $purchaseReturn->reasonLabel() }}</p>
                </div>
                @endif
            </div>
            <div class="col-6">
                <div class="table-responsive">
                    <table class="table table-sm table-borderless text-end mb-0">
                        <tr class="border-top">
                            <td class="fs-5 fw-bold text-dark">{{ __('purchases.grand_total') }}:</td>
                            <td class="fs-5 fw-bold text-primary">@npr($purchaseReturn->total)</td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>

        <div class="text-center pt-4 border-top text-muted small">
            @php $invoiceFooter = $purchase->shop->settings['invoice_footer'] ?? null; @endphp
            @if(is_string($invoiceFooter) && $invoiceFooter !== '')
                <p class="mb-2">{!! nl2br(e($invoiceFooter)) !!}</p>
            @endif
            <p class="mb-1 fw-semibold">{{ __('ui.thank_you_business') }}</p>
            <p class="mb-0 opacity-75">{{ __('ui.generated_via', ['app' => config('app.name', 'Dukaan OS')]) }}</p>
        </div>
    </div>
</body>
</html>
