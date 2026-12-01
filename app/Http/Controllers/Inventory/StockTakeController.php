<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\CancelStockTake;
use App\Actions\Inventory\CompleteStockTake;
use App\Actions\Inventory\RecordStockCount;
use App\Actions\Inventory\StartStockTake;
use App\Enums\StockTakeStatus;
use App\Exceptions\StockTakeCompletionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreStockTakeRequest;
use App\Http\Requests\Inventory\UpdateStockTakeCountsRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Models\Warehouse;
use App\Services\Inventory\StockTakeVarianceService;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class StockTakeController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', StockTake::class);

        $takes = StockTake::query()
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->latest('started_at')
            ->paginate(20)
            ->withQueryString();

        $openTake = StockTake::query()
            ->whereIn('status', [StockTakeStatus::Draft->value, StockTakeStatus::Counting->value])
            ->latest('started_at')
            ->first();

        return view('stock-takes.index', compact('takes', 'openTake'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', StockTake::class);

        $categories = Category::query()->orderBy('name')->get();
        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;

        $productCount = Product::query()
            ->where('track_stock', true)
            ->where('is_active', true)
            ->when($categoryId !== null, fn ($query) => $query->where('category_id', $categoryId))
            ->count();

        return view('stock-takes.create', compact('categories', 'productCount', 'categoryId'));
    }

    public function store(StoreStockTakeRequest $request, StartStockTake $startStockTake): RedirectResponse
    {
        try {
            $data = $request->validated();
            $options = [];
            if (! empty($data['category_id'])) {
                $options['category_id'] = (int) $data['category_id'];
            }
            if (! empty($data['note'])) {
                $options['note'] = (string) $data['note'];
            }

            $take = $startStockTake->execute(TenantContext::shop(), auth()->user(), $options);

            return redirect()->route('stock-takes.show', $take)
                ->with('status', __('stock_takes.started_success'));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', __('common.error_generic'));
        }
    }

    public function show(Request $request, StockTake $stockTake): View
    {
        $this->authorize('view', $stockTake);

        $search = $request->string('search')->toString();
        $uncountedOnly = $request->boolean('uncounted');

        $items = $stockTake->items()
            ->with('product')
            ->when($search !== '', function ($query) use ($search) {
                $query->whereHas('product', function ($productQuery) use ($search) {
                    $productQuery->where('name', 'like', '%'.$search.'%')
                        ->orWhere('sku', 'like', '%'.$search.'%');
                });
            })
            ->when($uncountedOnly, fn ($query) => $query->whereNull('counted_qty'))
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        $totalCount = $stockTake->items()->count();
        $countedCount = $stockTake->items()->whereNotNull('counted_qty')->count();

        return view('stock-takes.show', compact(
            'stockTake',
            'items',
            'totalCount',
            'countedCount',
            'search',
            'uncountedOnly'
        ));
    }

    public function updateCounts(UpdateStockTakeCountsRequest $request, StockTake $stockTake): RedirectResponse
    {
        $this->authorize('record', $stockTake);

        try {
            DB::transaction(function () use ($request, $stockTake): void {
                foreach ($request->validated('counts', []) as $itemId => $value) {
                    if ($value === null || trim((string) $value) === '') {
                        continue;
                    }

                    $item = StockTakeItem::query()
                        ->where('stock_take_id', $stockTake->id)
                        ->findOrFail($itemId);

                    app(RecordStockCount::class)->execute(
                        $stockTake,
                        $item->product,
                        (string) $value,
                        auth()->user()
                    );
                }
            });

            $queryParams = $request->only(['page', 'search', 'uncounted']);

            return redirect()->route('stock-takes.show', array_merge(
                ['stockTake' => $stockTake],
                $queryParams
            ))->with('status', __('stock_takes.counts_saved'));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', __('common.error_generic'));
        }
    }

    public function cancel(StockTake $stockTake): RedirectResponse
    {
        $this->authorize('view', $stockTake);

        try {
            app(CancelStockTake::class)->execute($stockTake, auth()->user());

            return redirect()->route('stock-takes.index')
                ->with('status', __('stock_takes.cancelled_success'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', __('common.error_generic'));
        }
    }

    public function variance(Request $request, StockTake $stockTake, StockTakeVarianceService $varianceService): View
    {
        $this->authorize('view', $stockTake);

        $variance = $varianceService->handle($stockTake);
        $warehousesCount = Warehouse::query()->where('shop_id', $stockTake->shop_id)->count();
        $differencesOnly = $request->boolean('differences_only', true);

        $rows = collect($variance['rows']);
        if ($differencesOnly) {
            $rows = $rows->filter(function (array $row): bool {
                return $row['difference'] !== null
                    && Money::compare((string) $row['difference'], '0', 3) !== 0;
            })->values();
        }

        $page = (int) $request->input('page', 1);
        $perPage = 50;
        $paginatedRows = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('stock-takes.variance', [
            'stockTake' => $stockTake,
            'variance' => $variance,
            'warehousesCount' => $warehousesCount,
            'differencesOnly' => $differencesOnly,
            'rows' => $paginatedRows,
        ]);
    }

    public function complete(StockTake $stockTake, CompleteStockTake $completeStockTake): RedirectResponse
    {
        $this->authorize('view', $stockTake);

        try {
            $result = $completeStockTake->execute($stockTake, auth()->user());

            return redirect()->route('stock-takes.variance', $stockTake)->with('status', __('stock_takes.completed_success', [
                'adjusted' => $result['adjusted_count'],
                'skipped' => $result['skipped_count'],
                'gain' => format_npr($result['gain_value']),
                'loss' => format_npr($result['loss_value']),
            ]));
        } catch (StockTakeCompletionException $e) {
            return redirect()->route('stock-takes.variance', $stockTake)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('stock-takes.variance', $stockTake)->with('error', __('common.error_generic'));
        }
    }

    public function print(StockTake $stockTake, StockTakeVarianceService $varianceService): View
    {
        $this->authorize('view', $stockTake);

        $variance = $varianceService->handle($stockTake);

        return view('stock-takes.print', compact('stockTake', 'variance'));
    }
}
