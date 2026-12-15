<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitApplicationRequest;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\StudentApplicationResource;
use App\Models\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ApplicationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $student = $request->user('web')->student()->firstOrFail();

        return StudentApplicationResource::collection(
            $student->applications()->with('opportunity.company')->latest('submitted_at')->orderByDesc('id')->get()
        );
    }

    public function store(SubmitApplicationRequest $request): JsonResponse
    {
        $data = $request->validated();

        $application = DB::transaction(function () use ($request, $data): Application {
            $student = $request->user('web')->student()->firstOrFail();
            $opportunity = OpportunityController::visible()->lockForUpdate()->find($data['opportunity_id']);

            if (! $opportunity) {
                throw ValidationException::withMessages(['opportunity_id' => 'This opportunity is unavailable.']);
            }

            $cv = $student->cv()->lockForUpdate()->first();
            if (! $cv || ! $cv->file_path || ! Storage::disk('local')->fileExists($cv->file_path)) {
                throw ValidationException::withMessages(['cv' => 'Upload your CV before applying.']);
            }

            $now = now();
            // The unique student/opportunity pair also protects concurrent submissions.
            $application = $student->applications()->firstOrCreate(
                ['opportunity_id' => $opportunity->id],
                ['status' => 'pending', 'submitted_at' => $now, 'status_updated_at' => $now],
            );

            if (! $application->wasRecentlyCreated) {
                throw ValidationException::withMessages(['opportunity_id' => 'You have already applied to this opportunity.']);
            }

            $application->statusHistories()->create([
                'old_status' => null,
                'new_status' => 'pending',
                'changed_by' => null,
                'changed_at' => $now,
            ]);

            return $application;
        }, 3);

        return (new ApplicationResource($application))->response()->setStatusCode(201);
    }
}
