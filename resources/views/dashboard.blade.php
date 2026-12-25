@extends('layouts.app')

@section('title', __('dashboard.title') . ' — ' . config('app.name'))

@section('content')
<div class="container-fluid p-0">
    <!-- Welcome Banner -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-2 border-bottom">
        <div>
            <h2 class="fw-bold mb-1" style="color: #1a3a5c;">
                {{ __('dashboard.welcome', ['name' => auth()->user()->name]) }}
            </h2>
            <p class="text-muted mb-0 small">
                {{ __('dashboard.overview') }} &mdash; <span class="fw-medium text-dark">{{ $shop->name }}</span>
                <span class="badge bg-secondary-subtle text-secondary ms-1 d-none d-sm-inline-block">{{ $membership?->role?->name ?? __('ui.staff') }}</span>
            </p>
        </div>

        @if (can_route('pos') || can_route('settings.shop'))
        <div class="action-row mt-3 mt-md-0 d-flex gap-2">
            @canRoute('pos')
            <a href="{{ route('pos') }}" class="btn btn-primary d-flex align-items-center gap-1">
                <i class="bi bi-cart-plus"></i>
                <span>{{ __('dashboard.new_sale') }}</span>
            </a>
            @endCanRoute
            @canRoute('settings.shop')
            <a href="{{ route('settings.shop') }}" class="btn btn-outline-secondary d-flex align-items-center gap-1" aria-label="{{ __('common.nav.settings') }}">
                <i class="bi bi-gear" aria-hidden="true"></i>
                <span class="d-none d-sm-inline">{{ __('common.nav.settings') }}</span>
            </a>
            @endCanRoute
        </div>
        @endif
    </div>

    <!-- Stat Cards -->
    @if (can_route('sales.index') || can_route('cash.index') || can_route('udhar.outstanding') || can_route('stock.alerts'))
    <div class="row g-3 mb-4">
        <!-- Today's Sales -->
        @canRoute('sales.index')
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card stat-card--sales h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="stat-label">{{ __('dashboard.stats.today_sales') }}</span>
                    <i class="bi bi-receipt text-primary fs-4"></i>
                </div>
                <div class="stat-value text-primary mb-1">@npr(0)</div>
                <small class="text-muted">{{ __('dashboard.bills_today', ['count' => 0]) }}</small>
            </div>
        </div>
        @endCanRoute

        <!-- Cash in Hand -->
        @canRoute('cash.index')
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card stat-card--cash h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="stat-label">{{ __('dashboard.stats.cash_in_hand') }}</span>
                    <i class="bi bi-cash-stack text-success fs-4"></i>
                </div>
                <div class="stat-value text-success mb-1">@npr(0)</div>
                <small class="text-muted">{{ __('dashboard.drawer_active') }}</small>
            </div>
        </div>
        @endCanRoute

        <!-- Udhar Dues -->
        @canRoute('udhar.outstanding')
        <div class="col-12 col-sm-6 col-xl-3">
            <a href="{{ route('udhar.outstanding') }}" class="text-decoration-none">
                <div class="stat-card stat-card--udhar h-100">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="stat-label text-dark">{{ __('dashboard.stats.udhar_dues') }}</span>
                        <i class="bi bi-journal-bookmark text-danger fs-4"></i>
                    </div>
                    <div class="stat-value text-danger mb-1">@npr($totalUdhar ?? '0.00')</div>
                    <small class="text-muted">{{ __('dashboard.from_customers', ['count' => $udharCustomerCount ?? 0]) }}</small>
                </div>
            </a>
        </div>
        @endCanRoute

        <!-- Low Stock Alert -->
        @canRoute('stock.alerts')
        <div class="col-12 col-sm-6 col-xl-3">
            <a href="{{ route('stock.alerts') }}" class="text-decoration-none">
                <div class="stat-card stat-card--stock h-100 {{ $lowStockCount > 0 ? 'border-warning' : '' }}">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="stat-label text-dark">{{ __('dashboard.stats.low_stock') }}</span>
                        <i class="bi bi-exclamation-diamond {{ $lowStockCount > 0 ? 'text-warning' : 'text-info' }} fs-4"></i>
                    </div>
                    <div class="stat-value {{ $lowStockCount > 0 ? 'text-warning fw-bold' : 'text-info' }} mb-1">
                        @qty($lowStockCount)
                    </div>
                    <small class="text-muted">{{ __('dashboard.below_reorder') }}</small>
                </div>
            </a>
        </div>
        @endCanRoute
    </div>
    @endif

    <!-- Today at a glance -->
    @canRoute('reports.daily-summary')
    @if($daily !== null)
    <div class="card shadow-sm border-0 rounded-3 mb-4">
        <div class="card-header bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="fw-bold mb-0 text-dark">
                <i class="bi bi-speedometer2 text-primary me-2"></i>{{ __('daily.title') }}
            </h5>
            <a href="{{ route('reports.daily-summary') }}" class="btn btn-outline-primary btn-sm">
                {{ __('daily.title') }}<i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
        <div class="card-body pt-0 small">
            <div class="row g-3 text-center">
                <div class="col-6 col-md-3">
                    <small class="text-muted text-uppercase">{{ __('daily.net_sales') }}</small>
                    <div class="h5 fw-bold text-primary mb-0 amount-nowrap">@npr($daily['sales']['net_sales'])</div>
                </div>
                <div class="col-6 col-md-3">
                    <small class="text-muted text-uppercase">{{ __('daily.cash') }}</small>
                    <div class="h5 fw-bold text-success mb-0 amount-nowrap">@npr($daily['cash']['net'])</div>
                </div>
                <div class="col-6 col-md-3">
                    <small class="text-muted text-uppercase">{{ __('daily.udhar_collected') }}</small>
                    <div class="h5 fw-bold mb-0 amount-nowrap">@npr($daily['udhar']['collected'])</div>
                </div>
                <div class="col-6 col-md-3">
                    <small class="text-muted text-uppercase">{{ __('daily.low_stock_count') }}</small>
                    <div class="h5 fw-bold mb-0">@qty($daily['stock']['low_stock_count'])</div>
                </div>
            </div>
        </div>
    </div>
    @endif
    @endCanRoute

    <!-- Quick Actions -->
    @if (can_route('pos') || can_route('udhar.outstanding') || can_route('products.create') || can_route('expenses.create'))
    <div class="card shadow-sm border-0 rounded-3 mb-4">
        <div class="card-header bg-white border-0 py-3">
            <h5 class="fw-bold mb-0 text-dark">
                <i class="bi bi-lightning-charge text-warning me-2"></i>{{ __('dashboard.quick_actions') }}
            </h5>
        </div>
        <div class="card-body pt-0">
            <div class="row g-2">
                @canRoute('pos')
                <div class="col-6 col-md-3">
                    <a href="{{ route('pos') }}" class="btn btn-light border w-100 py-3 text-start d-flex align-items-center gap-2">
                        <i class="bi bi-cart-plus fs-4 text-primary flex-shrink-0"></i>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-semibold text-dark" title="{{ __('dashboard.new_sale') }}">{{ __('dashboard.new_sale') }}</div>
                            <small class="text-muted" title="{{ __('dashboard.pos_billing') }}">{{ __('dashboard.pos_billing') }}</small>
                        </div>
                    </a>
                </div>
                @endCanRoute
                @canRoute('udhar.outstanding')
                <div class="col-6 col-md-3">
                    <a href="{{ route('udhar.outstanding') }}" class="btn btn-light border w-100 py-3 text-start d-flex align-items-center gap-2">
                        <i class="bi bi-wallet2 fs-4 text-success flex-shrink-0"></i>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-semibold text-dark" title="{{ __('dashboard.receive_udhar') }}">{{ __('dashboard.receive_udhar') }}</div>
                            <small class="text-muted" title="{{ __('dashboard.customer_khata') }}">{{ __('dashboard.customer_khata') }}</small>
                        </div>
                    </a>
                </div>
                @endCanRoute
                @canRoute('products.create')
                <div class="col-6 col-md-3">
                    <a href="{{ route('products.create') }}" class="btn btn-light border w-100 py-3 text-start d-flex align-items-center gap-2">
                        <i class="bi bi-box-seam fs-4 text-info flex-shrink-0"></i>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-semibold text-dark" title="{{ __('dashboard.add_product') }}">{{ __('dashboard.add_product') }}</div>
                            <small class="text-muted" title="{{ __('dashboard.inventory_catalog') }}">{{ __('dashboard.inventory_catalog') }}</small>
                        </div>
                    </a>
                </div>
                @endCanRoute
                @canRoute('expenses.create')
                <div class="col-6 col-md-3">
                    <a href="{{ route('expenses.create') }}" class="btn btn-light border w-100 py-3 text-start d-flex align-items-center gap-2">
                        <i class="bi bi-cash fs-4 text-danger flex-shrink-0"></i>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-semibold text-dark" title="{{ __('dashboard.record_expense') }}">{{ __('dashboard.record_expense') }}</div>
                            <small class="text-muted" title="{{ __('dashboard.shop_outflow') }}">{{ __('dashboard.shop_outflow') }}</small>
                        </div>
                    </a>
                </div>
                @endCanRoute
            </div>
        </div>
    </div>
    @endif

    <!-- Recent Activity Placeholder -->
    <div class="card shadow-sm border-0 rounded-3">
        <div class="card-header bg-white border-0 py-3">
            <h5 class="fw-bold mb-0 text-dark">
                <i class="bi bi-clock-history text-secondary me-2"></i>{{ __('dashboard.recent_activity') }}
            </h5>
        </div>
        <div class="card-body text-center py-5 text-muted">
            <i class="bi bi-inbox fs-1 d-block mb-2 text-muted opacity-50"></i>
            <p class="mb-0">{{ __('dashboard.no_activity') }}</p>
        </div>
    </div>
</div>
@endsection
