<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateApplicationStatusRequest;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\CompanyApplicationResource;
use App\Models\Application;
use App\Models\Opportunity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class CompanyApplicationController extends Controller
{
    public function index(Request $request, Opportunity $opportunity): AnonymousResourceCollection
    {
        abort_unless($request->user('web')->company?->id === $opportunity->company_id, 403);

        return CompanyApplicationResource::collection(
            $opportunity->applications()->with('student.user')->latest('submitted_at')->orderByDesc('id')->get()
        );
    }

    public function show(Request $request, Application $application): CompanyApplicationResource
    {
        abort_unless($request->user('web')->company?->id === $application->opportunity->company_id, 403);

        return new CompanyApplicationResource($application->load('student.user', 'student.skills', 'student.interests'));
    }

    public function updateStatus(UpdateApplicationStatusRequest $request, Application $application): ApplicationResource
    {
        $status = $request->validated('status');
        $actor = $request->user('web');

        return DB::transaction(function () use ($application, $status, $actor): ApplicationResource {
            $now = now();

            // Compare the authorized snapshot in the write itself. SQLite has no row-level FOR UPDATE.
            $updated = Application::query()->whereKey($application->id)
                ->where('status', $application->status)
                ->whereIn('opportunity_id', $actor->company->opportunities()->select('id'))
                ->update(['status' => $status, 'status_updated_at' => $now]);

            abort_unless($updated === 1, 409, 'The application changed. Refresh it before trying again.');

            $application->statusHistories()->create([
                'old_status' => $application->status,
                'new_status' => $status,
                'changed_by' => $actor->id,
                'changed_at' => $now,
            ]);

            return new ApplicationResource($application->fresh());
        }, 3);
    }
}
