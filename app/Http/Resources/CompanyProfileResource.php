<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Company */
class CompanyProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'industry' => $this->industry,
            'location' => $this->location,
            'website' => $this->website,
            'description' => $this->description,
            'representative' => [
                'full_name' => $this->user->full_name,
                'email' => $this->user->email,
            ],
        ];
    }
}
