<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')?->role === 'student';
    }

    public function rules(): array
    {
        return [
            'opportunity_id' => ['required', 'integer', 'regex:/^[1-9][0-9]*$/'],
            'student_id' => ['missing'],
            'user_id' => ['missing'],
            'cv_id' => ['missing'],
            'status' => ['missing'],
            'submitted_at' => ['missing'],
            'status_updated_at' => ['missing'],
        ];
    }
}
