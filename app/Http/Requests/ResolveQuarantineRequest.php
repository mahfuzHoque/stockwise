<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ResolveQuarantineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageLedger() ?? false;
    }

    public function rules(): array
    {
        return [
            // The service checks the upper limit against the locked record.
            'release_quantity' => ['required', 'integer', 'min:0'],
            'resolution_note' => ['required', 'string', 'max:1000'],
        ];
    }
}
