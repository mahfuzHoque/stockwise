<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Feature 5 - validates creating/editing a minimum stock level for one
 * product + warehouse pair, including the unique-pair rule (ignoring the
 * current row on update). The database also has a unique index on this
 * pair, so a race condition still fails safely with a DB exception even if
 * this check is somehow bypassed.
 */
class ReorderRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageAlerts() ?? false;
    }

    public function rules(): array
    {
        $ruleId = $this->route('reorderRule')?->id;

        return [
            'product_id' => [
                'required',
                'integer',
                'exists:products,id',
                Rule::unique('reorder_rules', 'product_id')
                    ->where(fn ($query) => $query->where('warehouse_id', $this->input('warehouse_id')))
                    ->ignore($ruleId),
            ],

            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],

            'min_level' => ['required', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_id.unique' => 'A reorder rule already exists for this product and warehouse.',
            'min_level.min' => 'Minimum level must be zero or greater.',
        ];
    }
}
