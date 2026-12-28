<?php

namespace App\Http\Requests;

use App\Support\TextLimits;
use Closure;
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
        // Text saved before the current limits stays editable (see TextLimits).
        $user = $this->user('web');
        $student = $user?->student;

        return [
            'full_name' => ['required', 'string', TextLimits::max('full_name', $user?->full_name)],
            'university' => ['nullable', 'string', TextLimits::max('university', $student?->university)],
            'major' => ['nullable', 'string', TextLimits::max('major', $student?->major)],
            'skills' => ['array', 'max:'.TextLimits::MAX_TAGS],
            'skills.*' => ['string', $this->tagRule($student?->skills()->pluck('name')->all() ?? [])],
            'interests' => ['array', 'max:'.TextLimits::MAX_TAGS],
            'interests.*' => ['string', $this->tagRule($student?->interests()->pluck('name')->all() ?? [])],
        ];
    }

    /**
     * Each new skill or interest fits the tag limit; one the student already lists may
     * be longer, because it was added before the limit was lowered.
     *
     * @param  list<string>  $stored
     */
    private function tagRule(array $stored): Closure
    {
        $kept = array_map('mb_strtolower', $stored);

        return function (string $attribute, mixed $value, Closure $fail) use ($kept): void {
            if (is_string($value) && mb_strlen($value) > TextLimits::of('tag') && ! in_array(mb_strtolower($value), $kept, true)) {
                $fail(str_starts_with($attribute, 'skills')
                    ? 'Each skill can be at most '.TextLimits::of('tag').' characters.'
                    : 'Each interest can be at most '.TextLimits::of('tag').' characters.');
            }
        };
    }

    public function messages(): array
    {
        return [
            'skills.max' => 'You can add up to '.TextLimits::MAX_TAGS.' skills.',
            'interests.max' => 'You can add up to '.TextLimits::MAX_TAGS.' interests.',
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
