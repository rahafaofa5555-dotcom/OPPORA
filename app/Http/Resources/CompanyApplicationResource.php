<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class CompanyApplicationResource extends ApplicationResource
{
    public function toArray(Request $request): array
    {
        $student = $this->student;

        return parent::toArray($request) + [
            'applicant' => [
                'full_name' => $student->user->full_name,
                $this->mergeWhen($student->relationLoaded('skills'), fn () => [
                    'university' => $student->university,
                    'major' => $student->major,
                    'skills' => $student->skills->pluck('name')->sort()->values(),
                    'interests' => $student->interests->pluck('name')->sort()->values(),
                    'cv_url' => route('company.applications.cv', $this->resource, false),
                ]),
            ],
        ];
    }
}
