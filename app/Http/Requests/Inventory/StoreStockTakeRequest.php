<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Models\StockTake;
use App\Tenancy\TenantContext;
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
        $shopId = TenantContext::has() ? TenantContext::getShopId() : 0;

        return [
            'category_id' => ['nullable', 'integer', "exists:categories,id,shop_id,{$shopId}"],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
