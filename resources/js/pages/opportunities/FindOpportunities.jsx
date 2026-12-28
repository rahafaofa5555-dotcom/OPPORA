import { useEffect, useState } from 'react';
import { useLocation, useSearchParams } from 'react-router-dom';
import PageHeader from '../../components/PageHeader';
import Button from '../../components/ui/Button';
import Alert from '../../components/ui/Alert';
import Tag from '../../components/ui/Tag';
import { api, readError } from '../../api/client';
import { TYPES, FIELDS, typeLabel, formatDate } from './options';
import { LIMITS } from '../../limits';

/*
 * FR-06 · Search & Filter Opportunities (doc ref S-03).
 * The search and filters live in the address (?q=…&type=…&field=…), so "Back to results"
 * from the details page and the browser Back button bring the same results back.
 */
export default function FindOpportunities() {
    const [params, setParams] = useSearchParams();
    const q = params.get('q') ?? '';
    const types = params.getAll('type');
    const field = params.get('field') ?? '';

    const [keyword, setKeyword] = useState(q); // what is typed in the box, before pressing Search
    const [results, setResults] = useState(null); // { items, total, page, lastPage }
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => setKeyword(q), [q]);

    // Load page 1 whenever the search or filters change.
    useEffect(() => {
        let active = true;
        setLoading(true);
        setError('');
        load(1)
            .then((r) => active && setResults(r))
            .catch((e) => active && setError(readError(e).message))
            .finally(() => active && setLoading(false));
        return () => {
            active = false;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [params.toString()]);

    async function load(page) {
        const query = new URLSearchParams(params);
        query.set('page', page);
        const { data, meta } = await api('get', '/api/opportunities?' + query.toString());
        return { items: data, total: meta.total, page: meta.current_page, lastPage: meta.last_page, q: query.get('q') ?? '' };
    }

    async function showMore() {
        setLoading(true);
        try {
            const next = await load(results.page + 1);
            setResults((r) => ({ ...next, items: [...r.items, ...next.items] }));
        } catch (e) {
            setError(readError(e).message);
        } finally {
            setLoading(false);
        }
    }

    // Change one part of the search and keep the rest.
    function change(edit) {
        const next = new URLSearchParams(params);
        edit(next);
        setParams(next);
    }

    function search(e) {
        e.preventDefault();
        change((p) => (keyword.trim() ? p.set('q', keyword.trim()) : p.delete('q')));
    }

    function toggleType(value) {
        change((p) => {
            const selected = types.includes(value) ? types.filter((t) => t !== value) : [...types, value];
            p.delete('type');
            selected.forEach((t) => p.append('type', t));
        });
    }

    const filtered = types.length > 0 || field !== '';
    const fields = field && !FIELDS.includes(field) ? [field, ...FIELDS] : FIELDS;

    return (
        <>
            <PageHeader title="Find opportunities" subtitle="Only open opportunities with a future deadline are shown." />

            <form onSubmit={search} role="search" className="mb-6 flex gap-3">
                <label htmlFor="search-q" className="sr-only">
                    Search opportunities
                </label>
                <input
                    id="search-q"
                    type="search"
                    value={keyword}
                    onChange={(e) => setKeyword(e.target.value)}
                    maxLength={LIMITS.search}
                    placeholder="Search by title, skill or company"
                    className="h-10 min-w-0 flex-1 rounded-lg border border-line-strong bg-white px-4 text-sm text-ink placeholder:text-muted focus-ring"
                />
                <Button type="submit">Search</Button>
            </form>

            <div className="grid items-start gap-6 lg:grid-cols-[280px_minmax(0,1fr)]">
                <aside className="rounded-xl border border-line bg-white p-6 shadow-card" aria-label="Filters">
                    <h2 className="mb-4 text-lg font-semibold text-ink">Filters</h2>

                    <fieldset className="mb-5">
                        <legend className="mb-2 text-[13px] font-semibold text-ink">Type</legend>
                        {TYPES.map((t) => (
                            <label key={t.value} className="flex cursor-pointer items-center gap-2 py-1 text-sm text-ink">
                                <input
                                    type="checkbox"
                                    checked={types.includes(t.value)}
                                    onChange={() => toggleType(t.value)}
                                    className="h-4 w-4 rounded border-line-strong accent-primary"
                                />
                                {t.label}
                            </label>
                        ))}
                    </fieldset>

                    <label htmlFor="filter-field" className="mb-1.5 block text-[13px] font-semibold text-ink">
                        Field
                    </label>
                    <select
                        id="filter-field"
                        value={field}
                        onChange={(e) => change((p) => (e.target.value ? p.set('field', e.target.value) : p.delete('field')))}
                        className="h-10 w-full rounded-lg border border-line-strong bg-white px-3 text-sm text-ink focus-ring"
                    >
                        <option value="">All fields</option>
                        {fields.map((f) => (
                            <option key={f} value={f}>
                                {f}
                            </option>
                        ))}
                    </select>

                    <Button
                        variant="secondary"
                        size="sm"
                        className="mt-5"
                        disabled={!filtered}
                        onClick={() =>
                            change((p) => {
                                p.delete('type');
                                p.delete('field');
                            })
                        }
                    >
                        Clear filters
                    </Button>
                </aside>

                <section aria-busy={loading}>
                    {error && <Alert type="error">{error}</Alert>}
                    {!results && !error && <p className="text-ink-2" role="status">Loading opportunities…</p>}

                    {results && (
                        <>
                            <p className="mb-3 text-sm text-ink-2" role="status">
                                {results.total} {results.total === 1 ? 'result' : 'results'}
                                {results.q && (
                                    <>
                                        {' '}
                                        for <span className="font-semibold text-ink">“{results.q}”</span>
                                    </>
                                )}
                            </p>
                            {results.items.length === 0 ? (
                                <div className="rounded-xl border border-line bg-white p-8 text-center shadow-card">
                                    <p className="font-semibold text-ink">No opportunities match your search.</p>
                                    <p className="mt-1 text-ink-2">Try another keyword or clear the filters.</p>
                                </div>
                            ) : (
                                <ul className={'grid gap-4 transition-opacity ' + (loading ? 'opacity-60' : '')}>
                                    {results.items.map((o) => (
                                        <OpportunityCard key={o.id} opportunity={o} />
                                    ))}
                                </ul>
                            )}
                            {results.page < results.lastPage && (
                                <div className="mt-6 text-center">
                                    <Button variant="secondary" onClick={showMore} disabled={loading}>
                                        {loading ? 'Loading…' : 'Show more'}
                                    </Button>
                                </div>
                            )}
                        </>
                    )}
                </section>
            </div>
        </>
    );
}

export function OpportunityCard({ opportunity: o }) {
    const { search } = useLocation(); // remembered so "Back to results" returns to this search
    return (
        <li className="flex flex-col gap-4 rounded-xl border border-line bg-white p-6 shadow-card sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0">
                <h2 className="user-text line-clamp-3 text-base font-semibold text-ink" title={o.title}>{o.title}</h2>
                <p className="user-text mt-1 line-clamp-2 text-sm text-ink-2">
                    {o.company.name}
                    {o.company.location && ` · ${o.company.location}`}
                </p>
                <div className="mt-3 flex flex-wrap gap-2">
                    <Tag variant="primary">{typeLabel(o.type)}</Tag>
                    <Tag>{o.field}</Tag>
                </div>
            </div>
            <div className="flex shrink-0 items-end justify-between gap-3 sm:flex-col sm:items-end">
                <div className="sm:text-right">
                    <p className="text-[13px] text-ink-2">Deadline</p>
                    <p className="font-semibold text-ink">{formatDate(o.deadline)}</p>
                </div>
                <Button size="sm" to={`/opportunities/${o.id}`} state={{ search }} aria-label={`View details: ${o.title}`}>
                    View details
                </Button>
            </div>
        </li>
    );
}
