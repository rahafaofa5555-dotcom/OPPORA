<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FR-04: a representative updates the company name, industry, location, website and description.
 */
class UpdateCompanyProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')?->role === 'company';
    }

    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (['name', 'industry', 'location', 'website', 'description'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $value = trim($value);
                $value = $value === '' ? null : $value;
            }
            $clean[$field] = $value;
        }

        // Accept "www.example.com" by adding https:// when no scheme is given.
        if (is_string($clean['website']) && ! preg_match('~^https?://~i', $clean['website'])) {
            $clean['website'] = 'https://'.$clean['website'];
        }

        $this->merge($clean);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'industry' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'company name'];
    }
}
