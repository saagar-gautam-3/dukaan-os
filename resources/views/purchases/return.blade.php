@extends('layouts.app')

@section('title', __('purchases.return_title') . ' — ' . config('app.name'))

@section('content')
<div class="container-fluid p-0">
    <h2 class="fw-bold mb-3">{{ __('purchases.return_title') }}</h2>
    <form method="POST" action="{{ route('purchases.return.store', $purchase) }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('purchases.product') }}</th>
                    <th>{{ __('purchases.quantity') }}</th>
                    <th>{{ __('purchases.return_quantity') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($purchase->items as $item)
                    <tr>
                        <td>{{ $item->product->name }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td>
                            <input type="number" step="0.001" name="items[{{ $loop->index }}][quantity]" value="0" class="form-control">
                            <input type="hidden" name="items[{{ $loop->index }}][purchase_item_id]" value="{{ $item->id }}">
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="mb-3">
            <label class="form-label">{{ __('purchases.return_reason') }}</label>
            <select name="reason" class="form-select" required>
                @foreach(['damaged' => __('purchases.return_reason_damaged'), 'wrong_item' => __('purchases.return_reason_wrong_item'), 'expired' => __('purchases.return_reason_expired'), 'excess' => __('purchases.return_reason_excess'), 'other' => __('purchases.return_reason_other')] as $r => $label)
                    <option value="{{ $r }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary">{{ __('purchases.submit_return') }}</button>
    </form>
</div>
@endsection
