<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStockTakeCountsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $take = $this->route('stockTake');

        return $take instanceof StockTake
            && ($this->user()?->can('record', $take) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'counts' => ['required', 'array', 'max:100'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $take = $this->route('stockTake');
            $counts = $this->input('counts');

            if (! is_array($counts)) {
                return;
            }

            if (count($counts) > 100) {
                $validator->errors()->add('counts', __('errors.too_many_entries'));

                return;
            }

            foreach ($counts as $itemId => $value) {
                if (! ctype_digit((string) $itemId)) {
                    $validator->errors()->add('counts', __('errors.invalid_stock_take_item'));

                    continue;
                }

                if (! $take instanceof StockTake || ! StockTakeItem::query()
                    ->where('id', (int) $itemId)
                    ->where('stock_take_id', $take->id)
                    ->exists()) {
                    $validator->errors()->add('counts', __('errors.invalid_stock_take_item'));

                    continue;
                }

                if ($value === null || trim((string) $value) === '') {
                    continue;
                }

                $raw = trim((string) $value);
                if (! preg_match('/^\d+(\.\d{1,3})?$/', $raw)) {
                    $validator->errors()->add('counts.'.((string) $itemId), __('errors.counted_qty_invalid'));

                    continue;
                }

                if (Money::compare($raw, '9999999.999', 3) > 0) {
                    $validator->errors()->add('counts.'.((string) $itemId), __('errors.counted_qty_too_large'));
                }
            }
        });
    }
}
