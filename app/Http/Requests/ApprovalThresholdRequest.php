<?php

namespace App\Http\Requests;

use App\Models\Procurement\ApprovalThreshold;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates creating and editing an approval threshold (Feature 22).
 */
class ApprovalThresholdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageBudgets() ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var ApprovalThreshold|null $threshold null on create */
        $threshold = $this->route('approval_threshold');

        return [
            'min_amount' => [
                'required', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99',
                Rule::unique('approval_thresholds', 'min_amount')->ignore($threshold?->getKey()),
            ],
            'required_role' => ['required', Rule::in(array_keys(ApprovalThreshold::ROLES))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'min_amount.unique' => 'A threshold with this minimum amount already exists.',
        ];
    }
}
