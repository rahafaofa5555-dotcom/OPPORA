<?php

namespace App\Http\Requests;

use App\Models\Opportunity;
use App\Support\TextLimits;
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
        // On edit, text saved before the current limits stays editable (see TextLimits).
        // Only the company's own opportunity counts, so nothing about another company's text shows.
        $saved = $this->route('opportunity');
        $ownId = $this->user('web')?->company?->id;
        $saved = $saved instanceof Opportunity && $ownId !== null && $saved->company_id === $ownId ? $saved : null;

        return [
            'title' => ['required', 'string', TextLimits::max('opportunity_title', $saved?->title)],
            'type' => ['required', Rule::in(self::TYPES)],
            'field' => ['required', 'string', TextLimits::max('opportunity_field', $saved?->field)],
            'description' => ['required', 'string', TextLimits::max('opportunity_description', $saved?->description)],
            'requirements' => ['required', 'string', TextLimits::max('opportunity_requirements', $saved?->requirements)],
            'responsibilities' => ['required', 'string', TextLimits::max('opportunity_responsibilities', $saved?->responsibilities)],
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
