<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateApplicationStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('web');

        return $user?->role === 'company'
            && $user->company?->id === $this->route('application')->opportunity->company_id;
    }

    public function rules(): array
    {
        $allowed = match ($this->route('application')->status) {
            'pending' => ['under_review'],
            'under_review' => ['accepted', 'rejected'],
            default => [],
        };

        return [
            'status' => ['bail', 'required', 'string', Rule::in($allowed)],
            'changed_by' => ['missing'],
            'changed_at' => ['missing'],
            'status_updated_at' => ['missing'],
            'old_status' => ['missing'],
            'new_status' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return ['status.in' => 'This status transition is not allowed.'];
    }
}
