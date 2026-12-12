<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveOpportunityRequest;
use App\Http\Resources\OpportunityResource;
use App\Models\Application;
use App\Models\Company;
use App\Models\Opportunity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/*
 * FR-05 · Manage Opportunities (company side).
 * A representative publishes, edits and closes the company's own opportunities.
 * Closed opportunities keep their applications and are hidden from students.
 */
class CompanyOpportunityController extends Controller
{
    /** The company's opportunities and the numbers shown on the dashboard. */
    public function index(Request $request): JsonResponse
    {
        $company = $this->company($request);

        $opportunities = $company->opportunities()
            ->withCount('applications')
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderBy('deadline')
            ->get();

        $applications = Application::query()->whereIn('opportunity_id', $opportunities->pluck('id'));

        return response()->json([
            'company' => ['name' => $company->name],
            'stats' => [
                'open' => $opportunities->where('status', 'open')->count(),
                'applications' => (clone $applications)->count(),
                'pending' => (clone $applications)->where('status', 'pending')->count(),
                'under_review' => (clone $applications)->where('status', 'under_review')->count(),
            ],
            'data' => OpportunityResource::collection($opportunities),
        ]);
    }

    public function store(SaveOpportunityRequest $request): JsonResponse
    {
        $opportunity = $this->company($request)->opportunities()->create([
            ...$request->validated(),
            'status' => 'open',
            'posted_at' => now(),
        ]);

        return (new OpportunityResource($opportunity->fresh()))->response()->setStatusCode(201);
    }

    public function show(Request $request, Opportunity $opportunity): OpportunityResource
    {
        $this->authorizeOwner($request, $opportunity);

        return new OpportunityResource($opportunity);
    }

    public function update(SaveOpportunityRequest $request, Opportunity $opportunity): OpportunityResource
    {
        $this->authorizeOwner($request, $opportunity);
        abort_if($opportunity->status === 'closed', 422, 'A closed opportunity cannot be edited.');

        $opportunity->update($request->validated());

        return new OpportunityResource($opportunity->fresh());
    }

    /** Closing is final: the opportunity stops accepting applications and leaves student search. */
    public function close(Request $request, Opportunity $opportunity): OpportunityResource
    {
        $this->authorizeOwner($request, $opportunity);

        $opportunity->update(['status' => 'closed']);

        return new OpportunityResource($opportunity->fresh());
    }

    private function company(Request $request): Company
    {
        return $request->user('web')->company()->firstOrFail();
    }

    private function authorizeOwner(Request $request, Opportunity $opportunity): void
    {
        abort_unless($opportunity->company_id === $this->company($request)->id, 403, 'This opportunity belongs to another company.');
    }
}
