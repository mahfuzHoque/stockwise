<?php

namespace App\Http\Requests;

use App\Models\MasterData\Supplier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates creating and editing a supplier (Feature 7).
 */
class SupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageSuppliers() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'email' => is_string($this->email) ? strtolower(trim($this->email)) : $this->email,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Supplier|null $supplier null on create, bound model on update */
        $supplier = $this->route('supplier');

        return [
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('suppliers', 'name')->ignore($supplier?->getKey()),
            ],
            'contact_person' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'lead_time_days' => ['required', 'integer', 'min:0', 'max:3650'],
            // "sometimes": when omitted the model/database default (active) applies.
            'status' => ['sometimes', Rule::in([Supplier::STATUS_ACTIVE, Supplier::STATUS_INACTIVE])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'A supplier with this name already exists.',
            'lead_time_days.min' => 'Lead time cannot be negative.',
        ];
    }
}
