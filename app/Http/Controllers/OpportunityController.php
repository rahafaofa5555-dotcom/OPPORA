<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchOpportunitiesRequest;
use App\Http\Resources\OpportunityResource;
use App\Models\Opportunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/*
 * Opportunities as students see them (FR-06 · Search & Filter Opportunities).
 * Only open opportunities whose deadline has not passed are shown.
 */
class OpportunityController extends Controller
{
    public const PER_PAGE = 20;

    public function index(SearchOpportunitiesRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $query = self::visible()->with('company');

        // Keyword: matches the title, field, description, requirements or company name.
        if (filled($filters['q'] ?? null)) {
            $like = '%'.self::escapeLike($filters['q']).'%';
            $query->where(function (Builder $q) use ($like) {
                foreach (['title', 'field', 'description', 'requirements'] as $column) {
                    $q->orWhereRaw("$column LIKE ? ESCAPE '!'", [$like]);
                }
                $q->orWhereHas('company', fn (Builder $c) => $c->whereRaw("name LIKE ? ESCAPE '!'", [$like]));
            });
        }

        if (! empty($filters['type'])) {
            $query->whereIn('type', $filters['type']);
        }

        if (filled($filters['field'] ?? null)) {
            $query->where('field', $filters['field']);
        }

        $opportunities = $query
            ->orderBy('deadline')
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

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
            ->where('deadline', '>=', today()->toDateString()); // dates are stored as YYYY-MM-DD
    }

    /** So "100%" or "a_b" are searched as typed, not as wildcards. */
    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
