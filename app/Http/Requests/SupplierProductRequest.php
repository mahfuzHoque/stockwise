<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates linking a product to a supplier (POST) and editing the agreed price (PATCH).
 * When the route has a {product} parameter only the price is validated.
 */
class SupplierProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageSuppliers() ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'agreed_price' => ['required', 'numeric', 'gt:0', 'decimal:0,4', 'max:99999999.9999'],
        ];

        // Linking a new product also needs the product id.
        if (! $this->route('product')) {
            $rules['product_id'] = ['required', 'integer', 'exists:products,id'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'agreed_price.gt' => 'The agreed price must be greater than 0.',
            'product_id.required' => 'Please choose a product to link.',
        ];
    }
}
