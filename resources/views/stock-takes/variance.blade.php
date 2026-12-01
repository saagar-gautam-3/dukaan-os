@extends('layouts.app')

@section('title', __('stock_takes.variance_title', ['take' => $stockTake->take_no]) . ' — ' . config('app.name'))

@section('content')
<div class="container-fluid p-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-2 border-bottom">
        <div>
            <h2 class="fw-bold mb-1" style="color: #1a3a5c;">
                <i class="bi bi-clipboard-data me-2"></i>{{ __('stock_takes.variance_title', ['take' => $stockTake->take_no]) }}
            </h2>
            <p class="mb-0">
                <span class="badge bg-secondary">{{ $stockTake->status->label() }}</span>
                <span class="ms-2 text-muted small">{{ __('stock_takes.started_by_at', ['user' => $stockTake->startedBy?->name, 'date' => $stockTake->started_at?->format('Y-m-d H:i')]) }}</span>
                @if ($stockTake->completed_at)
                    <span class="ms-2 text-muted small">{{ __('stock_takes.completed_by_at', ['user' => $stockTake->completedBy?->name, 'date' => $stockTake->completed_at?->format('Y-m-d H:i')]) }}</span>
                @endif
            </p>
            @if ($stockTake->note)
                <p class="text-muted small mb-0 mt-1">{{ $stockTake->note }}</p>
            @endif
        </div>
        <div class="mt-3 mt-md-0 d-flex gap-2">
            @if ($stockTake->isOpen())
                <a href="{{ route('stock-takes.show', $stockTake) }}" class="btn btn-outline-secondary">{{ __('stock_takes.back_to_counts') }}</a>
            @endif
            @if ($stockTake->status === \App\Enums\StockTakeStatus::Completed)
                <a href="{{ route('stock-takes.print', $stockTake) }}" target="_blank" class="btn btn-outline-primary">{{ __('stock_takes.print') }}</a>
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

    @if ($warehousesCount > 1)
        <div class="alert alert-warning">{{ __('stock_takes.multi_warehouse_notice') }}</div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="small text-muted">{{ __('stock_takes.counted') }}</div>
                    <div class="h5 mb-0">{{ $variance['totals']['counted_items_count'] }} / {{ count($variance['rows']) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="small text-muted">{{ __('stock_takes.skipped') }}</div>
                    <div class="h5 mb-0">{{ $variance['totals']['skipped_count'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="small text-muted">
                        {{ __('stock_takes.total_gain') }}
                        @if ($stockTake->status !== \App\Enums\StockTakeStatus::Completed)
                            ({{ __('stock_takes.preview') }})
                        @endif
                    </div>
                    <div class="h5 mb-0">@npr($variance['totals']['total_gain_value'])</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="small text-muted">
                        {{ __('stock_takes.total_loss') }}
                        @if ($stockTake->status !== \App\Enums\StockTakeStatus::Completed)
                            ({{ __('stock_takes.preview') }})
                        @endif
                    </div>
                    <div class="h5 mb-0">@npr($variance['totals']['total_loss_value'])</div>
                </div>
            </div>
        </div>
    </div>

    <form method="GET" action="{{ route('stock-takes.variance', $stockTake) }}" class="mb-3 d-flex gap-2 align-items-center flex-wrap">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="differences_only" value="1" id="differences_only" @checked($differencesOnly)>
            <label class="form-check-label" for="differences_only">{{ __('stock_takes.differences_only') }}</label>
        </div>
        <button type="submit" class="btn btn-outline-primary btn-sm">{{ __('common.apply') }}</button>
        <a href="{{ route('stock-takes.variance', ['stockTake' => $stockTake, 'differences_only' => 0]) }}" class="btn btn-outline-secondary btn-sm">{{ __('stock_takes.show_all') }}</a>
    </form>

    <div class="d-none d-md-block">
        <div class="table-responsive">
            <table class="table align-middle">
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
                    @forelse ($rows as $row)
                        <tr>
                            <td>{{ $row['product']?->name ?? '—' }}</td>
                            <td class="text-end">@qty($row['system_qty'], 3)</td>
                            <td class="text-end">
                                @if ($row['counted_qty'] === null)
                                    <span class="text-muted">{{ __('stock_takes.not_counted') }}</span>
                                @else
                                    @qty($row['counted_qty'], 3)
                                @endif
                            </td>
                            <td class="text-end">
                                @if ($row['difference'] === null)
                                    <span class="text-muted">{{ __('stock_takes.not_counted') }}</span>
                                @else
                                    @php
                                        $sign = \App\Support\Money::compare((string) $row['difference'], '0', 3) >= 0 ? '+' : '';
                                    @endphp
                                    {{ $sign }}@qty($row['difference'], 3)
                                    ({{ \App\Support\Money::compare((string) $row['difference'], '0', 3) >= 0 ? __('stock_takes.gain') : __('stock_takes.loss') }})
                                @endif
                            </td>
                            <td class="text-end">@npr($row['unit_cost'])</td>
                            <td class="text-end">
                                @if ($row['variance_value'] === null)
                                    <span class="text-muted">{{ __('stock_takes.not_counted') }}</span>
                                @else
                                    @npr($row['variance_value'])
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted">{{ __('stock_takes.no_differences') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="d-md-none">
        @forelse ($rows as $row)
            <div class="card mb-2">
                <div class="card-body">
                    <div class="fw-bold">{{ $row['product']?->name }}</div>
                    <div class="small text-muted">{{ __('stock_takes.system_qty') }}: @qty($row['system_qty'], 3)</div>
                    <div class="small">{{ __('stock_takes.counted_qty') }}:
                        @if ($row['counted_qty'] === null)
                            {{ __('stock_takes.not_counted') }}
                        @else
                            @qty($row['counted_qty'], 3)
                        @endif
                    </div>
                    <div class="small">{{ __('stock_takes.difference') }}:
                        @if ($row['difference'] === null)
                            {{ __('stock_takes.not_counted') }}
                        @else
                            @php $sign = \App\Support\Money::compare((string) $row['difference'], '0', 3) >= 0 ? '+' : ''; @endphp
                            {{ $sign }}@qty($row['difference'], 3)
                        @endif
                    </div>
                    <div class="small">{{ __('stock_takes.variance_value') }}:
                        @if ($row['variance_value'] === null)
                            {{ __('stock_takes.not_counted') }}
                        @else
                            @npr($row['variance_value'])
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="alert alert-info">{{ __('stock_takes.no_differences') }}</div>
        @endforelse
    </div>

    <div class="mt-3">
        {{ $rows->links() }}
    </div>

    @if ($stockTake->status === \App\Enums\StockTakeStatus::Counting && $variance['totals']['counted_items_count'] > 0)
        <div class="mt-4">
            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#completeModal">{{ __('stock_takes.review_complete') }}</button>
        </div>

        <div class="modal fade" id="completeModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">{{ __('stock_takes.complete_confirm_title') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('common.close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p>{{ __('stock_takes.complete_confirm_body', ['skipped' => $variance['totals']['skipped_count']]) }}</p>
                    </div>
                    <div class="modal-footer">
                        <form method="POST" action="{{ route('stock-takes.complete', $stockTake) }}" id="completeForm">
                            @csrf
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('common.cancel') }}</button>
                            <button type="submit" class="btn btn-success" id="completeButton">{{ __('stock_takes.complete') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var form = document.getElementById('completeForm');
                var button = document.getElementById('completeButton');
                if (form && button) {
                    form.addEventListener('submit', function () { button.disabled = true; });
                }
            });
        </script>
        @endpush
    @endif
</div>
@endsection