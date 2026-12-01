<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Models\StockTake;
use App\Traits\NormalizesNepaliInput;
use Illuminate\Foundation\Http\FormRequest;

class StoreStockTakeRequest extends FormRequest
{
    use NormalizesNepaliInput;

    public function authorize(): bool
    {
        return $this->user()?->can('create', StockTake::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
