<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReceivePurchaseOrderRequest extends FormRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();
        if (is_string($data['delivery_reference'] ?? null)) {
            $data['delivery_reference'] = mb_strtoupper(trim($data['delivery_reference']));
        }
        if (is_array($data['quantities'] ?? null)) {
            // Leave an input blank when this delivery contains none of that line.
            $data['quantities'] = array_filter($data['quantities'], fn ($q) => $q !== null && $q !== '');
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            'delivery_reference' => ['required', 'string', 'max:80'],
            'quantities' => ['required', 'array', 'min:1'],
            'quantities.*' => ['bail', 'required', 'integer', 'min:1', 'max:99999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'quantities.required' => 'Enter accepted units for at least one line.',
            'quantities.*.integer' => 'Accepted units must be whole numbers.',
            'quantities.*.min' => 'Enter a positive quantity or leave the box empty.',
        ];
    }
}
