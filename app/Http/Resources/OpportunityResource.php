<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Opportunity */
class OpportunityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'type' => $this->type,
            'field' => $this->field,
            'description' => $this->description,
            'requirements' => $this->requirements,
            'responsibilities' => $this->responsibilities,
            'deadline' => $this->deadline?->toDateString(),
            'status' => $this->status,
            'posted_at' => $this->posted_at?->toIso8601String(),
            'company' => $this->whenLoaded('company', fn () => [
                'name' => $this->company->name,
                'location' => $this->company->location,
                'industry' => $this->company->industry,
                'website' => $this->company->website,
                'description' => $this->company->description,
            ]),
            // Only on the company's own list (withCount).
            'applications_count' => $this->whenCounted('applications'),
        ];
    }
}
