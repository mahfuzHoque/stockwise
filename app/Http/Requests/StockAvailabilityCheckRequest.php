<?php

namespace App\Http\Requests;

use App\Services\StockAvailabilityCheckResult;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockAvailabilityCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canViewStockAvailability() ?? false;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'request_type' => ['required', Rule::in(StockAvailabilityCheckResult::REQUEST_TYPES)],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4', 'max:99999999.9999'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_id.required' => 'Select a product to check.',
            'warehouse_id.required' => 'Select a warehouse to check.',
            'request_type.in' => 'Choose issue, transfer, or reservation.',
            'quantity.gt' => 'Requested quantity must be greater than zero.',
        ];
    }
}
