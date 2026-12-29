<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReceivePurchaseOrderRequest extends FormRequest
{
    private const QUANTITY_FIELDS = ['quantities', 'rejected', 'quarantined'];

    public function validationData(): array
    {
        $data = parent::validationData();
        if (is_string($data['delivery_reference'] ?? null)) {
            $data['delivery_reference'] = mb_strtoupper(trim($data['delivery_reference']));
        }
        foreach (self::QUANTITY_FIELDS as $field) {
            if (is_array($data[$field] ?? null)) {
                // Leave an input blank when this delivery contains none of that line.
                $data[$field] = array_filter($data[$field], fn ($q) => $q !== null && $q !== '');
            }
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            // QC- references are reserved for units released from quarantine.
            'delivery_reference' => ['required', 'string', 'max:80', 'not_regex:/^QC-/'],
            'quantities' => ['required_without_all:rejected,quarantined', 'array'],
            'quantities.*' => ['bail', 'required', 'integer', 'min:1', 'max:99999999'],
            'rejected' => ['sometimes', 'array'],
            'rejected.*' => ['bail', 'required', 'integer', 'min:1', 'max:99999999'],
            'quarantined' => ['sometimes', 'array'],
            'quarantined.*' => ['bail', 'required', 'integer', 'min:1', 'max:99999999'],
            'reasons' => ['sometimes', 'array'],
            'reasons.*' => ['nullable', 'string', 'max:1000'],
            'lots' => ['sometimes', 'array'],
            'lots.*' => ['nullable', 'required_with:expiries.*', 'string', 'max:100'],
            'expiries' => ['sometimes', 'array'],
            'expiries.*' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        $messages = [
            'delivery_reference.not_regex' => 'References starting with QC- are reserved for quarantine releases.',
            'quantities.required_without_all' => 'Enter accepted, rejected or quarantined units for at least one line.',
            'lots.*.required_with' => 'Enter the lot number for every line that has an expiry date.',
            'expiries.*.after_or_equal' => 'These goods have expired. Reject them and leave the expiry date blank.',
        ];
        foreach (self::QUANTITY_FIELDS as $field) {
            $messages["{$field}.*.integer"] = 'Units must be whole numbers.';
            $messages["{$field}.*.min"] = 'Enter a positive quantity or leave the box empty.';
        }

        return $messages;
    }
}
