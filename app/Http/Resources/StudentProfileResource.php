<?php

namespace App\Http\Resources;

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
            // Read-only here; uploading and replacing is feature/cv-management.
            'cv' => $this->cv ? [
                'file_name' => $this->cv->file_name,
                'file_size_kb' => $this->cv->file_size_kb,
                'uploaded_at' => $this->cv->uploaded_at?->toIso8601String(),
            ] : null,
        ];
    }
}
