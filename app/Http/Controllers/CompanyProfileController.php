<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCompanyProfileRequest;
use App\Http\Resources\CompanyProfileResource;
use App\Models\Company;
use Illuminate\Http\Request;

class CompanyProfileController extends Controller
{
    public function show(Request $request): CompanyProfileResource
    {
        return new CompanyProfileResource($this->profile($request));
    }

    public function update(UpdateCompanyProfileRequest $request): CompanyProfileResource
    {
        $company = $this->profile($request);
        $company->update($request->validated());

        return new CompanyProfileResource($company->fresh('user'));
    }

    private function profile(Request $request): Company
    {
        return $request->user('web')->company()->with('user')->firstOrFail();
    }
}
