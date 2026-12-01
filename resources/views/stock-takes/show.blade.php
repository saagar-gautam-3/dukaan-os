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

    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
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

        <div class="d-none d-md-block">
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('stock_takes.product') }}</th>
                            <th>{{ __('stock_takes.sku') }}</th>
                            <th>{{ __('stock_takes.unit') }}</th>
                            <th class="text-end">{{ __('stock_takes.system_qty') }}</th>
                            <th>{{ __('stock_takes.counted_qty') }}</th>
                            <th class="text-end">{{ __('stock_takes.difference') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $item)
                            <tr>
                                <td>{{ $item->product?->name }}</td>
                                <td>{{ $item->product?->sku }}</td>
                                <td>{{ $item->product?->unit?->name ?? $item->product?->unit?->symbol }}</td>
                                <td class="text-end">@qty($item->system_qty, 3)</td>
                                <td>
                                    @if ($stockTake->isOpen())
                                        <input type="text" inputmode="decimal" step="any" name="counts[{{ $item->id }}]" value="{{ old('counts.'.$item->id, $item->counted_qty) }}" class="form-control" style="max-width: 140px;">
                                    @else
                                        @qty($item->counted_qty, 3)
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if ($item->counted_qty !== null)
                                        @php
                                            $diff = (string) $item->difference;
                                            $sign = \App\Support\Money::compare($diff, '0', 3) >= 0 ? '+' : '';
                                        @endphp
                                        <span>{{ $sign }}@qty($diff, 3)</span>
                                        <span class="text-muted small ms-1">
                                            ({{ \App\Support\Money::compare($diff, '0', 3) >= 0 ? __('stock_takes.gain') : __('stock_takes.loss') }})
                                        </span>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="d-md-none">
            @foreach ($items as $item)
                <div class="card mb-2">
                    <div class="card-body">
                        <div class="fw-bold">{{ $item->product?->name }}</div>
                        <div class="small text-muted">{{ $item->product?->sku }} · {{ $item->product?->unit?->name ?? $item->product?->unit?->symbol }}</div>
                        <div class="small mt-1">{{ __('stock_takes.system_qty') }}: @qty($item->system_qty, 3)</div>
                        <div class="mt-2">
                            @if ($stockTake->isOpen())
                                <input type="text" inputmode="decimal" step="any" name="counts[{{ $item->id }}]" value="{{ old('counts.'.$item->id, $item->counted_qty) }}" class="form-control form-control-lg">
                            @else
                                <div>{{ __('stock_takes.counted_qty') }}: @qty($item->counted_qty, 3)</div>
                            @endif
                        </div>
                        <div class="small mt-1">
                            @if ($item->counted_qty !== null)
                                @php
                                    $diff = (string) $item->difference;
                                    $sign = \App\Support\Money::compare($diff, '0', 3) >= 0 ? '+' : '';
                                @endphp
                                {{ __('stock_takes.difference') }}: {{ $sign }}@qty($diff, 3)
                                ({{ \App\Support\Money::compare($diff, '0', 3) >= 0 ? __('stock_takes.gain') : __('stock_takes.loss') }})
                            @endif
                        </div>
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