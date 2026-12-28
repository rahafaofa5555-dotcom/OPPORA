<?php

namespace App\Http\Requests;

use App\Support\TextLimits;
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
        // Text saved before the current limits stays editable (see TextLimits).
        $company = $this->user('web')?->company;

        return [
            'name' => ['required', 'string', TextLimits::max('company_name', $company?->name)],
            'industry' => ['nullable', 'string', TextLimits::max('industry', $company?->industry)],
            'location' => ['nullable', 'string', TextLimits::max('location', $company?->location)],
            'website' => ['nullable', 'string', TextLimits::max('website', $company?->website), 'url:http,https'],
            'description' => ['nullable', 'string', TextLimits::max('company_description', $company?->description)],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'company name'];
    }
}
