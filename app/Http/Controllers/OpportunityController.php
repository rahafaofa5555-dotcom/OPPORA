<?php

namespace App\Http\Controllers;

use App\Http\Resources\OpportunityResource;
use App\Models\Opportunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/*
 * Opportunities as students see them (FR-06).
 * Only open opportunities whose deadline has not passed are shown.
 * Keyword search and type/field filters come with feature/search-filtering.
 */
class OpportunityController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $opportunities = self::visible()
            ->with('company')
            ->orderBy('deadline')
            ->orderByDesc('posted_at')
            ->get();

        return OpportunityResource::collection($opportunities);
    }

    public function show(int $id): OpportunityResource
    {
        $opportunity = self::visible()->with('company')->find($id);
        abort_unless($opportunity, 404, 'This opportunity is closed or no longer available.');

        return new OpportunityResource($opportunity);
    }

    /** @return Builder<Opportunity> */
    public static function visible(): Builder
    {
        return Opportunity::query()
            ->where('status', 'open')
            ->whereDate('deadline', '>=', today());
    }
}
