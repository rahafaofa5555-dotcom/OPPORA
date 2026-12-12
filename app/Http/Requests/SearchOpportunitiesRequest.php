<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FR-06: search open opportunities by keyword and filter them by type and field.
 *   ?q=software&type[]=internship&field=Software Engineering&page=2
 */
class SearchOpportunitiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route already requires a signed-in student
    }

    protected function prepareForValidation(): void
    {
        $type = $this->input('type');
        if (is_string($type)) {
            $type = $type === '' ? [] : explode(',', $type); // also accept ?type=internship,entry_level_job
        }

        $this->merge([
            'q' => is_string($this->input('q')) ? trim($this->input('q')) : $this->input('q'),
            'type' => $type,
        ]);
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'array'],
            'type.*' => [Rule::in(SaveOpportunityRequest::TYPES)],
            'field' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
