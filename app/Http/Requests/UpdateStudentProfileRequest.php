<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FR-03: a student updates name, university, major, skills and interests.
 * (The CV is handled separately in feature/cv-management.)
 */
class UpdateStudentProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')?->role === 'student';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'full_name' => is_string($this->full_name) ? trim($this->full_name) : $this->full_name,
            'university' => self::blankToNull($this->university),
            'major' => self::blankToNull($this->major),
            'skills' => self::cleanList($this->input('skills', [])),
            'interests' => self::cleanList($this->input('interests', [])),
        ]);
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255'],
            'university' => ['nullable', 'string', 'max:255'],
            'major' => ['nullable', 'string', 'max:255'],
            'skills' => ['array', 'max:30'],
            'skills.*' => ['string', 'max:100'],
            'interests' => ['array', 'max:30'],
            'interests.*' => ['string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'skills.max' => 'You can add up to 30 skills.',
            'interests.max' => 'You can add up to 30 interests.',
            'skills.*.max' => 'Each skill can be at most 100 characters.',
            'interests.*.max' => 'Each interest can be at most 100 characters.',
        ];
    }

    private static function blankToNull(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /** Trim names, drop empty ones and remove case-insensitive duplicates. */
    private static function cleanList(mixed $items): mixed
    {
        if (! is_array($items)) {
            return $items;
        }

        $clean = [];
        foreach ($items as $item) {
            if ($item === null) {
                continue; // empty entries arrive as null
            }
            if (! is_string($item)) {
                $clean[] = $item; // left for the validator to reject

                continue;
            }
            $item = trim($item);
            if ($item !== '' && ! in_array(mb_strtolower($item), array_map(fn ($c) => is_string($c) ? mb_strtolower($c) : $c, $clean), true)) {
                $clean[] = $item;
            }
        }

        return $clean;
    }
}
