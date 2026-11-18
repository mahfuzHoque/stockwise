<?php

namespace App\Http\Requests;

use App\Models\Procurement\Budget;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates creating and editing a budget (Feature 22).
 */
class BudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageBudgets() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'scope_value' => is_string($this->scope_value) ? trim($this->scope_value) : $this->scope_value,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'scope_type' => ['required', Rule::in(Budget::SCOPE_TYPES)],
            'scope_value' => ['required', 'string', 'max:255'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'limit_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:999999999999.99'],
            'status' => ['sometimes', Rule::in([Budget::STATUS_ACTIVE, Budget::STATUS_INACTIVE])],
        ];
    }

    /**
     * Extra business validation that needs the database:
     *  - an active budget may not overlap another active budget for the same scope
     *  - the limit cannot be lowered below what has already been spent
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Budget|null $budget */
            $budget = $this->route('budget');
            $status = $this->input('status', Budget::STATUS_ACTIVE);

            if ($status === Budget::STATUS_ACTIVE && Budget::hasOverlap(
                $this->input('scope_type'),
                $this->input('scope_value'),
                $this->input('period_start'),
                $this->input('period_end'),
                $budget?->getKey(),
            )) {
                $validator->errors()->add(
                    'period_start',
                    'An active budget for this department/category already covers part of this period.'
                );
            }

            if ($budget !== null
                && Budget::toCents($this->input('limit_amount')) < Budget::toCents($budget->spent_amount)) {
                $validator->errors()->add(
                    'limit_amount',
                    "The limit cannot be lower than the amount already spent ({$budget->spent_amount})."
                );
            }
        });
    }
}
