@extends('layouts.app')

@section('title', __('stock_takes.title') . ' — ' . config('app.name'))

@section('content')
<div class="container-fluid p-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-2 border-bottom">
        <div>
            <h2 class="fw-bold mb-1" style="color: #1a3a5c;">
                <i class="bi bi-clipboard-check me-2"></i>{{ __('stock_takes.title') }}
            </h2>
            <p class="text-muted mb-0 small">{{ __('stock_takes.subtitle') }}</p>
        </div>
        <div class="mt-3 mt-md-0">
            @if ($openTake)
                <a href="{{ route('stock-takes.show', $openTake) }}" class="btn btn-primary">
                    <i class="bi bi-play-fill me-1"></i>{{ __('stock_takes.continue') }}
                </a>
            @else
                <a href="{{ route('stock-takes.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1"></i>{{ __('stock_takes.start') }}
                </a>
            @endif
        </div>
    </div>

    <form method="GET" action="{{ route('stock-takes.index') }}" class="mb-3 d-flex gap-2 align-items-center">
        <select name="status" class="form-select" aria-label="{{ __('stock_takes.status') }}" style="max-width: 200px;" onchange="this.form.submit()">
            <option value="">{{ __('stock_takes.all_statuses') }}</option>
            @foreach (\App\Enums\StockTakeStatus::cases() as $status)
                <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
    </form>

    @if ($takes->isEmpty())
        <div class="alert alert-info">{{ __('stock_takes.empty') }}</div>
    @else
        <div class="d-none d-md-block">
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('stock_takes.take_no') }}</th>
                            <th>{{ __('stock_takes.status') }}</th>
                            <th>{{ __('stock_takes.started_at') }}</th>
                            <th>{{ __('stock_takes.completed_at') }}</th>
                            <th>{{ __('stock_takes.counted') }}</th>
                            <th class="text-end">{{ __('stock_takes.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($takes as $take)
                            <tr>
                                <td>{{ $take->take_no }}</td>
                                <td><span class="badge bg-secondary">{{ $take->status->label() }}</span></td>
                                <td>{{ format_shop_datetime($take->started_at, $take->shop?->timezone) }}</td>
                                <td>{{ format_shop_datetime($take->completed_at, $take->shop?->timezone) }}</td>
                                <td>{{ $take->counted_items_count }} / {{ $take->items()->count() }}</td>
                                <td class="text-end">
                                    <a href="{{ route('stock-takes.show', $take) }}" class="btn btn-sm btn-outline-primary">{{ __('common.view') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="d-md-none">
            @foreach ($takes as $take)
                <div class="card mb-2">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <strong>{{ $take->take_no }}</strong>
                            <span class="badge bg-secondary">{{ $take->status->label() }}</span>
                        </div>
                        <div class="small text-muted mt-1">{{ format_shop_datetime($take->started_at, $take->shop?->timezone) }}</div>
                        @if ($take->completed_at)
                            <div class="small text-muted">{{ format_shop_datetime($take->completed_at, $take->shop?->timezone) }}</div>
                        @endif
                        <a href="{{ route('stock-takes.show', $take) }}" class="btn btn-sm btn-outline-primary mt-2">{{ __('common.view') }}</a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-3">
            {{ $takes->links() }}
        </div>
    @endif
</div>
@endsection
