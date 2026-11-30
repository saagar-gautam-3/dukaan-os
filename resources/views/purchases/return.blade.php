@extends('layouts.app')

@section('title', __('purchases.return_title') . ' — ' . config('app.name'))

@section('content')
<div class="container-fluid p-0">
    <h2 class="fw-bold mb-3">{{ __('purchases.return_title') }}</h2>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('purchases.return.store', $purchase) }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>{{ __('purchases.product') }}</th>
                        <th class="text-center">{{ __('purchases.quantity') }}</th>
                        <th class="text-center">{{ __('purchases.returned') ?? 'Returned' }}</th>
                        <th class="text-center">{{ __('purchases.returnable') ?? 'Returnable' }}</th>
                        <th>{{ __('purchases.return_quantity') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($purchase->items as $index => $item)
                        @php
                            $alreadyReturned = (string) ($returned[$item->id] ?? '0.000');
                            $returnable = \App\Support\Money::subtract((string) $item->quantity, $alreadyReturned, 3);
                            if (\App\Support\Money::compare($returnable, '0', 3) < 0) { $returnable = '0.000'; }
                        @endphp
                        <tr>
                            <td>{{ $item->product->name }}</td>
                            <td class="text-center">{{ $item->quantity }}</td>
                            <td class="text-center">{{ $alreadyReturned }}</td>
                            <td class="text-center">{{ $returnable }}</td>
                            <td>
                                <input type="number" step="0.001" min="0" max="{{ $returnable }}"
                                    name="items[{{ $index }}][quantity]"
                                    value="{{ old('items.' . $index . '.quantity', 0) }}"
                                    class="form-control" style="min-height:44px;"
                                    @if($returnable <= 0) disabled @endif>
                                <input type="hidden" name="items[{{ $index }}][purchase_item_id]" value="{{ $item->id }}">
                                @error('items.' . $index . '.quantity')
                                    <div class="text-danger small">{{ $message }}</div>
                                @enderror
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mb-3">
            <label class="form-label">{{ __('purchases.return_reason') }}</label>
            <select name="reason" class="form-select" style="min-height:44px;" required>
                @foreach(['damaged' => __('purchases.return_reason_damaged'), 'wrong_item' => __('purchases.return_reason_wrong_item'), 'expired' => __('purchases.return_reason_expired'), 'excess' => __('purchases.return_reason_excess'), 'other' => __('purchases.return_reason_other')] as $r => $label)
                    <option value="{{ $r }}" @selected(old('reason') === $r)>{{ $label }}</option>
                @endforeach
            </select>
            @error('reason')
                <div class="text-danger small">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label class="form-label">{{ __('purchases.return_note') ?? 'Note' }}</label>
            <textarea name="note" maxlength="255" class="form-control" rows="2" style="min-height:44px;">{{ old('note') }}</textarea>
        </div>

        <button type="submit" class="btn btn-primary" style="min-height:44px;" onclick="return confirm('{{ __('purchases.return_confirm') ?? 'Confirm return?' }}')">
            {{ __('purchases.submit_return') }}
        </button>
    </form>
</div>
@endsection