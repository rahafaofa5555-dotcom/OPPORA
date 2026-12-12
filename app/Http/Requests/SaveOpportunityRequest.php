<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FR-05: a representative publishes or edits an opportunity with title, type, field,
 * description, requirements, responsibilities and a future application deadline (A-04).
 */
class SaveOpportunityRequest extends FormRequest
{
    public const TYPES = ['internship', 'entry_level_job'];

    public function authorize(): bool
    {
        return $this->user('web')?->role === 'company';
    }

    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (['title', 'type', 'field', 'description', 'requirements', 'responsibilities', 'deadline'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $value = trim(str_replace("\r\n", "\n", $value));
            }
            $clean[$field] = $value === '' ? null : $value;
        }

        $this->merge($clean);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(self::TYPES)],
            'field' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:5000'],
            'requirements' => ['required', 'string', 'max:3000'],
            'responsibilities' => ['required', 'string', 'max:3000'],
            'deadline' => ['required', 'date_format:Y-m-d', 'after:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.in' => 'Choose Internship or Entry-Level Job.',
            'field.required' => 'Choose a field.',
            'deadline.after' => 'The deadline must be a future date.',
            'deadline.date_format' => 'Enter the deadline as a date.',
        ];
    }
}
