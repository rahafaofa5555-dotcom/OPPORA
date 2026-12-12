<?php

namespace App\Http\Resources;

use App\Http\Controllers\CvController;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Student */
class StudentProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'full_name' => $this->user->full_name,
            'email' => $this->user->email,
            'university' => $this->university,
            'major' => $this->major,
            'skills' => $this->skills->pluck('name')->sortBy(fn ($n) => mb_strtolower($n))->values(),
            'interests' => $this->interests->pluck('name')->sortBy(fn ($n) => mb_strtolower($n))->values(),
            'cv' => $this->cv ? CvController::summary($this->cv) : null, // never the file path
        ];
    }
}
