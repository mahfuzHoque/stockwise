<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'sku' => [
                'required',
                'string',
                'max:100',
                'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('products', 'sku'),
            ],

            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'description' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'category' => [
                'required',
                'string',
                'max:100',
            ],

            'unit_of_measure' => [
                'required',
                'string',
                'max:50',
            ],

            'unit_cost' => [
                'required',
                'numeric',
                'min:0',
                'max:99999999.9999',
            ],
            'allocation_method' => ['sometimes', 'required', Rule::in(['fifo', 'fefo'])],
            
            'minimum_stock_level' => [
                'required',
                'integer',
                'min:0',
            ],

            'status' => [
                'required',
                Rule::in([
                    'active',
                    'inactive',
                    'discontinued',
                ]),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'sku.regex' => 'SKU may contain only letters, numbers, dots, underscores, and hyphens.',
            'sku.unique' => 'This SKU already exists.',
        ];
    }
}
