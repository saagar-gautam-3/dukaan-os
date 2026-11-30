<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Models\Purchase;
use Illuminate\Foundation\Http\FormRequest;

class ReturnPurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $purchase = $this->route('purchase');

        return $purchase instanceof Purchase && ($this->user()?->can('return', $purchase) ?? false);
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'in:damaged,wrong_item,expired,excess,other'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_item_id' => ['required', 'integer', 'exists:purchase_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
        ];
    }
}
