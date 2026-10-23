<?php

namespace App\Shared\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class RejectProspectiveMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rejection_reason' => ['required_without:reason', 'nullable', 'string', 'max:2000'],
            'reason' => ['required_without:rejection_reason', 'nullable', 'string', 'max:2000'],
        ];
    }
}
