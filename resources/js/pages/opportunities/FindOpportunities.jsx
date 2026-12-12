import { useEffect, useState } from 'react';
import PageHeader from '../../components/PageHeader';
import Button from '../../components/ui/Button';
import Alert from '../../components/ui/Alert';
import Tag from '../../components/ui/Tag';
import { api, readError } from '../../api/client';
import { typeLabel, formatDate } from './options';

// FR-06 · Find Opportunities (doc ref S-03). Search and filters: feature/search-filtering.
export default function FindOpportunities() {
    const [items, setItems] = useState(null);
    const [error, setError] = useState('');

    useEffect(() => {
        api('get', '/api/opportunities')
            .then(({ data }) => setItems(data))
            .catch((e) => setError(readError(e).message));
    }, []);

    return (
        <>
            <PageHeader title="Find opportunities" subtitle="Only open opportunities with a future deadline are shown." />

            {error && <Alert type="error">{error}</Alert>}
            {!items && !error && <p className="text-ink-2" role="status">Loading opportunities…</p>}

            {items && (
                <>
                    <p className="mb-3 text-sm text-ink-2" role="status">
                        {items.length} {items.length === 1 ? 'result' : 'results'}
                    </p>
                    {items.length === 0 ? (
                        <div className="rounded-xl border border-line bg-white p-8 text-center text-ink-2 shadow-card">
                            There are no open opportunities right now. Check back soon.
                        </div>
                    ) : (
                        <ul className="grid gap-4">
                            {items.map((o) => (
                                <OpportunityCard key={o.id} opportunity={o} />
                            ))}
                        </ul>
                    )}
                </>
            )}
        </>
    );
}

export function OpportunityCard({ opportunity: o }) {
    return (
        <li className="flex flex-col gap-4 rounded-xl border border-line bg-white p-6 shadow-card sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0">
                <h2 className="text-base font-semibold text-ink">{o.title}</h2>
                <p className="mt-1 text-sm text-ink-2">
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
                <Button size="sm" to={`/opportunities/${o.id}`} aria-label={`View details: ${o.title}`}>
                    View details
                </Button>
            </div>
        </li>
    );
}
