@extends('layouts.app')

@section('title', __('purchases.return_title') . ' — ' . config('app.name'))

@section('content')
<div class="container-fluid p-0">
    <h2 class="fw-bold mb-3">{{ __('purchases.return_no') }}: {{ $purchaseReturn->return_no }}</h2>
    <p>{{ __('purchases.purchase_no') }}: {{ $purchase->purchase_no }}</p>
    <p>{{ __('purchases.return_reason') }}: {{ $purchaseReturn->reason }}</p>
    <table class="table">
        <thead>
            <tr>
                <th>{{ __('purchases.product') }}</th>
                <th>{{ __('purchases.quantity') }}</th>
                <th>{{ __('purchases.unit_cost') }}</th>
                <th>{{ __('purchases.line_total') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($purchaseReturn->items as $item)
                <tr>
                    <td>{{ $item->product->name }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td>@npr($item->unit_cost)</td>
                    <td>@npr($item->return_amount)</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="fw-bold">{{ __('purchases.grand_total') }}: @npr($purchaseReturn->total)</p>
</div>
@endsection
