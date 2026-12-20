@extends('layouts.app')

@section('title', $stockTake->take_no . ' — ' . config('app.name'))

@section('content')
<div class="container-fluid p-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-2 border-bottom">
        <div>
            <h2 class="fw-bold mb-1" style="color: #1a3a5c;">
                <i class="bi bi-clipboard-check me-2"></i>{{ $stockTake->take_no }}
            </h2>
            <p class="mb-0">
                <span class="badge bg-secondary">{{ $stockTake->status->label() }}</span>
                <span class="ms-2 text-muted small">{{ __('stock_takes.progress', ['counted' => $countedCount, 'total' => $totalCount]) }}</span>
            </p>
            @if ($stockTake->note)
                <p class="text-muted small mb-0 mt-1">{{ $stockTake->note }}</p>
            @endif
        </div>
        <div class="mt-3 mt-md-0 d-flex gap-2">
            @if ($stockTake->isOpen())
                <form method="POST" action="{{ route('stock-takes.cancel', $stockTake) }}" onsubmit="return confirm('{{ __('stock_takes.cancel_confirm') }}');">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger">{{ __('stock_takes.cancel') }}</button>
                </form>
            @endif
            <a href="{{ route('stock-takes.index') }}" class="btn btn-outline-secondary">{{ __('common.back') }}</a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="GET" action="{{ route('stock-takes.show', $stockTake) }}" class="mb-3 row g-2">
        <div class="col-12 col-md-6">
            <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="{{ __('stock_takes.search_placeholder') }}">
        </div>
        <div class="col-6 col-md-3">
            <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="uncounted" value="1" id="uncounted" @checked($uncountedOnly)>
                <label class="form-check-label" for="uncounted">{{ __('stock_takes.uncounted_only') }}</label>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <button type="submit" class="btn btn-outline-primary w-100">{{ __('common.search') }}</button>
        </div>
    </form>

    <form method="POST" action="{{ route('stock-takes.counts.update', array_merge(['stockTake' => $stockTake], request()->only(['page', 'search', 'uncounted']))) }}">
        @csrf

        @if ($stockTake->isOpen())
            <div class="mb-2">
                <button type="submit" class="btn btn-primary">{{ __('stock_takes.save_counts') }}</button>
            </div>
        @endif

        <div class="stock-take-counts">
            <div class="row g-2 d-none d-md-flex fw-semibold border-bottom pb-2 mb-2">
                <div class="col-md-3">{{ __('stock_takes.product') }}</div>
                <div class="col-md-1">{{ __('stock_takes.sku') }}</div>
                <div class="col-md-1">{{ __('stock_takes.unit') }}</div>
                <div class="col-md-2 text-md-end">{{ __('stock_takes.system_qty') }}</div>
                <div class="col-md-2">{{ __('stock_takes.counted_qty') }}</div>
                <div class="col-md-3 text-md-end">{{ __('stock_takes.difference') }}</div>
            </div>
            @foreach ($items as $item)
                <div class="row g-2 align-items-center border-bottom py-3">
                    <div class="col-12 col-md-3">
                        <div class="fw-bold">{{ $item->product?->name }}</div>
                    </div>
                    <div class="col-6 col-md-1">
                        <span class="small text-muted d-md-none">{{ __('stock_takes.sku') }}: </span>{{ $item->product?->sku }}
                    </div>
                    <div class="col-6 col-md-1">
                        <span class="small text-muted d-md-none">{{ __('stock_takes.unit') }}: </span>{{ $item->product?->unit?->name ?? $item->product?->unit?->symbol }}
                    </div>
                    <div class="col-6 col-md-2 text-md-end">
                        <span class="small text-muted d-md-none">{{ __('stock_takes.system_qty') }}: </span>@qty($item->system_qty, 3)
                    </div>
                    <div class="col-6 col-md-2">
                        @if ($stockTake->isOpen())
                            <label class="small text-muted d-md-none" for="count-{{ $item->id }}">{{ __('stock_takes.counted_qty') }}</label>
                            <input type="text" inputmode="decimal" step="any" id="count-{{ $item->id }}" name="counts[{{ $item->id }}]" value="{{ old('counts.'.$item->id, $item->counted_qty) }}" class="form-control form-control-lg">
                        @else
                            <span class="small text-muted d-md-none">{{ __('stock_takes.counted_qty') }}: </span>@qty($item->counted_qty, 3)
                        @endif
                    </div>
                    <div class="col-12 col-md-3 text-md-end">
                        @if ($item->counted_qty !== null)
                            @php
                                $diff = (string) $item->difference;
                                $sign = \App\Support\Money::compare($diff, '0', 3) >= 0 ? '+' : '';
                            @endphp
                            <span class="small text-muted d-md-none">{{ __('stock_takes.difference') }}: </span>{{ $sign }}@qty($diff, 3)
                            <span class="text-muted small ms-md-1">
                                ({{ \App\Support\Money::compare($diff, '0', 3) >= 0 ? __('stock_takes.gain') : __('stock_takes.loss') }})
                            </span>
                        @else
                            <span class="small text-muted d-md-none">{{ __('stock_takes.difference') }}: </span>—
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        @if ($stockTake->isOpen())
            <div class="mt-2">
                <button type="submit" class="btn btn-primary">{{ __('stock_takes.save_counts') }}</button>
            </div>
        @endif
    </form>

    <div class="mt-3">
        {{ $items->links() }}
    </div>
</div>
@endsection
