<?php

namespace App\Http\Requests\Api\Inventory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenantId = $this->user()?->tenant_id;

        return [
            'id' => [
                'nullable',
                'integer',
                Rule::exists('stock_adjustments', 'id')->where('tenant_id', $tenantId),
            ],
            'status' => 'required|in:I,D,A',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('tenant_id', $tenantId),
            ],
            'items.*.actual_stock' => 'required|numeric|min:0',
            'items.*.reason' => 'nullable|string|max:255',
        ];
    }
}
