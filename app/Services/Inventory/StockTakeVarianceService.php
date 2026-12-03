<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\StockTakeStatus;
use App\Models\Shop;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Support\Money;
use App\Tenancy\TenantContext;
use InvalidArgumentException;

class StockTakeVarianceService
{
    /** @return array{rows: array<int, array<string, mixed>>, totals: array<string, int|string>} */
    public function handle(StockTake $take): array
    {
        if (TenantContext::has() && (int) TenantContext::getShopId() !== (int) $take->shop_id) {
            throw new InvalidArgumentException(__('errors.stock_take_not_found'));
        }

        $shop = Shop::findOrFail($take->shop_id);

        return TenantContext::runAs($shop, function () use ($take): array {
            $rows = StockTakeItem::with('product')
                ->where('stock_take_id', $take->id)
                ->get()
                ->map(function (StockTakeItem $item): array {
                    $systemQty = (string) $item->system_qty;
                    $countedQty = $item->counted_qty === null ? null : (string) $item->counted_qty;
                    $difference = $item->difference === null ? null : (string) $item->difference;

                    return [
                        'product' => $item->product,
                        'product_id' => (int) $item->product_id,
                        'system_qty' => $systemQty,
                        'counted_qty' => $countedQty,
                        'difference' => $difference,
                        'unit_cost' => (string) $item->unit_cost,
                        'variance_value' => $difference === null
                            ? null
                            : Money::round(Money::multiply($difference, (string) $item->unit_cost, 6), 2),
                    ];
                })
                ->sort(function (array $left, array $right): int {
                    if ($left['variance_value'] === null) {
                        return 1;
                    }
                    if ($right['variance_value'] === null) {
                        return -1;
                    }

                    $comparison = Money::compare(
                        $this->absolute((string) $right['variance_value']),
                        $this->absolute((string) $left['variance_value']),
                        2
                    );

                    return $comparison !== 0
                        ? $comparison
                        : $left['product_id'] <=> $right['product_id'];
                })
                ->values()
                ->all();

            $gain = '0.00';
            $loss = '0.00';
            $counted = 0;
            $adjusted = 0;

            foreach ($rows as $row) {
                if ($row['variance_value'] === null) {
                    continue;
                }

                $counted++;
                if (Money::compare((string) $row['difference'], '0', 3) !== 0) {
                    $adjusted++;
                }

                if (Money::compare((string) $row['variance_value'], '0', 2) > 0) {
                    $gain = Money::add($gain, (string) $row['variance_value'], 2);
                } elseif (Money::compare((string) $row['variance_value'], '0', 2) < 0) {
                    $loss = Money::add($loss, $this->absolute((string) $row['variance_value']), 2);
                }
            }

            if ($take->status === StockTakeStatus::Completed) {
                $gain = (string) $take->total_gain_value;
                $loss = (string) $take->total_loss_value;
                $counted = (int) $take->counted_items_count;
                $adjusted = (int) $take->adjusted_items_count;
            }

            return [
                'rows' => $rows,
                'totals' => [
                    'counted_items_count' => $counted,
                    'adjusted_items_count' => $adjusted,
                    'skipped_count' => count($rows) - $counted,
                    'total_gain_value' => $gain,
                    'total_loss_value' => $loss,
                    'net_value' => Money::subtract($gain, $loss, 2),
                ],
            ];
        });
    }

    private function absolute(string $value): string
    {
        return Money::compare($value, '0', 2) < 0
            ? Money::multiply($value, '-1', 2)
            : $value;
    }
}
