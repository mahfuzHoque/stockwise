<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PurchaseOrderDraftRequest extends FormRequest
{
    public function validationData(): array
    {
        // Each product has a single input keyed by its ID. Blank means omit it.
        $data = parent::validationData();
        if (is_array($data['quantities'] ?? null)) {
            $data['quantities'] = array_filter(
                $data['quantities'],
                static fn ($value) => $value !== null && $value !== ''
            );
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'min:1'],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'expected_delivery_date' => ['nullable', 'date_format:Y-m-d'],
            'quantities' => ['required', 'array', 'min:1'],
            'quantities.*' => ['bail', 'required', 'integer', 'min:1', 'max:99999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'quantities.required' => 'Enter a quantity for at least one product.',
            'quantities.*.integer' => 'Order quantities must be whole numbers.',
            'quantities.*.min' => 'Quantities must be positive. Leave a box empty to omit that item.',
        ];
    }
}
