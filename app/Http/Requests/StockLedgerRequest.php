<?php

namespace App\Http\Requests;

use App\Models\Inventory\StockLedger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Feature 3 - validates a manually-posted ledger entry (adjustment or
 * issue). Role access is also enforced by the `role:admin,warehouse_staff`
 * route middleware; authorize() re-checks it here too, matching the
 * dual-layer pattern already used by SupplierProductRequest/BudgetRequest.
 */
class StockLedgerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageLedger() ?? false;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],

            'type' => [
                'required',
                Rule::in([StockLedger::TYPE_ISSUE, StockLedger::TYPE_ADJUSTMENT]),
            ],

            // Always collected as a positive whole number (magnitude) from
            // the form; the controller applies the sign before handing it
            // to LedgerService::post(), which also re-checks it. An "issue"
            // is always a decrease. An "adjustment" can go either way, so
            // the form also asks for a direction in that case.
            'quantity' => ['required', 'integer', 'min:1'],

            'direction' => [
                Rule::requiredIf(fn () => $this->input('type') === StockLedger::TYPE_ADJUSTMENT),
                Rule::in(['increase', 'decrease']),
            ],

            'location_id' => [
                'nullable', 'integer',
                Rule::exists('locations', 'id')->where('warehouse_id', $this->input('warehouse_id')),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'location_id.exists' => 'Choose a location inside the selected warehouse.',
            'quantity.min' => 'Quantity must be a positive whole number greater than zero.',
            'type.in' => 'Manual entries can only be posted as an issue or an adjustment.',
            'direction.required_if' => 'Choose whether this adjustment increases or decreases stock.',
        ];
    }
}
