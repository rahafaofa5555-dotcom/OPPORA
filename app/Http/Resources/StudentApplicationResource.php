<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class StudentApplicationResource extends ApplicationResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'opportunity_title' => $this->opportunity->title,
            'company_name' => $this->opportunity->company->name,
        ];
    }
}
