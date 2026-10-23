<?php

namespace App\Shared\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'trainer_id' => ['required', 'integer', 'exists:users,id'],
            'member_id' => ['required', 'integer', 'exists:users,id'],
            'start_date' => ['required_without:scheduled_at', 'nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'scheduled_at' => ['required_without:start_date', 'nullable', 'date'],
            'session_date' => ['nullable', 'date'],
            'sessions_per_week' => ['nullable', 'integer', 'min:1', 'max:7'],
            'session_days' => ['nullable', 'array'],
            'session_days.*' => ['string'],
            'session_time' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'string', 'max:50'],
            'member_notes' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'base_price_per_session' => ['nullable', 'numeric', 'min:0'],
            'member_price_per_session' => ['nullable', 'numeric', 'min:0'],
            'total_member_price' => ['nullable', 'numeric', 'min:0'],
            'total_trainer_price' => ['nullable', 'numeric', 'min:0'],
            'total_sessions' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
