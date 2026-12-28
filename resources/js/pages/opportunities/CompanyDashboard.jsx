import { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import PageHeader from '../../components/PageHeader';
import Card from '../../components/ui/Card';
import Button from '../../components/ui/Button';
import Alert from '../../components/ui/Alert';
import StatusBadge from '../../components/ui/StatusBadge';
import { api, readError } from '../../api/client';
import { typeLabel, formatDate, isPast } from './options';

// FR-05 · Company Dashboard / Manage Opportunities (doc ref C-02)
export default function CompanyDashboard() {
    const [page, setPage] = useState(null); // { company, stats, data }
    const [error, setError] = useState('');
    const { state } = useLocation(); // set by the post/edit form after saving
    const [notice, setNotice] = useState(
        state?.saved ? { type: 'success', text: `"${state.saved.title}" was ${state.saved.action}.` } : null
    );
    const [confirming, setConfirming] = useState(null); // id of the opportunity being closed
    const [closing, setClosing] = useState(false);

    function load() {
        return api('get', '/api/company/opportunities')
            .then(setPage)
            .catch((e) => setError(readError(e).message));
    }

    useEffect(() => {
        load();
    }, []);

    async function close(opportunity) {
        setClosing(true);
        setNotice(null);
        try {
            await api('patch', `/api/company/opportunities/${opportunity.id}/close`);
            await load();
            setNotice({ type: 'success', text: `"${opportunity.title}" is now closed.` });
        } catch (e) {
            setNotice({ type: 'error', text: readError(e).message });
        } finally {
            setClosing(false);
            setConfirming(null);
        }
    }

    const actions = (o) => (
        <div className="flex flex-wrap items-center gap-2 xl:flex-nowrap">
            <Button size="sm" to={`/company/applications?opportunity=${o.id}`}>
                Applications
            </Button>
            {o.status === 'open' &&
                (confirming === o.id ? (
                    <>
                        <span className="text-[13px] text-ink-2">Close it?</span>
                        <Button size="sm" variant="secondary" onClick={() => close(o)} disabled={closing}>
                            {closing ? 'Closing…' : 'Yes, close'}
                        </Button>
                        <Button size="sm" variant="secondary" onClick={() => setConfirming(null)} disabled={closing}>
                            Keep open
                        </Button>
                    </>
                ) : (
                    <>
                        <Button size="sm" variant="secondary" to={`/company/opportunities/${o.id}/edit`}>
                            Edit
                        </Button>
                        <Button size="sm" variant="secondary" onClick={() => setConfirming(o.id)}>
                            Close
                        </Button>
                    </>
                ))}
        </div>
    );

    const deadline = (o) => (
        <>
            {formatDate(o.deadline)}
            {o.status === 'open' && isPast(o.deadline) && <span className="block text-[12px] text-muted">Deadline passed</span>}
        </>
    );

    return (
        <>
            <PageHeader
                title={
                    page ? (
                        <>
                            <span className="text-primary">{page.company.name}</span> <span className="whitespace-nowrap">– Opportunities</span>
                        </>
                    ) : (
                        'Opportunities'
                    )
                }
                subtitle="Opportunities published by your company."
                actions={<Button to="/company/opportunities/new">+ Post opportunity</Button>}
            />

            {error && <Alert type="error">{error}</Alert>}
            {notice && <Alert type={notice.type}>{notice.text}</Alert>}
            {!page && !error && <p className="text-ink-2" role="status">Loading opportunities…</p>}

            {page && (
                <>
                    <div className="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
                        <Stat label="Open opportunities" value={page.stats.open} />
                        <Stat label="Applications received" value={page.stats.applications} />
                        <Stat label={<StatusBadge status="pending" />} value={page.stats.pending} />
                        <Stat label={<StatusBadge status="under_review" />} value={page.stats.under_review} />
                    </div>

                    {page.data.length === 0 ? (
                        <Card>
                            <div className="py-8 text-center">
                                <p className="font-semibold text-ink">You have not posted any opportunities yet.</p>
                                <p className="mt-1 text-ink-2">Post your first internship or entry-level job so students can apply.</p>
                                <Button to="/company/opportunities/new" className="mt-4">
                                    + Post opportunity
                                </Button>
                            </div>
                        </Card>
                    ) : (
                        <section className="overflow-hidden rounded-xl border border-line bg-white shadow-card">
                            {/* Table on wide screens; cards below 1024 px, where seven columns no longer fit long titles */}
                            <div className="hidden overflow-x-auto lg:block">
                            <table className="w-full text-left text-sm">
                                <thead className="whitespace-nowrap bg-subtle text-[12px] font-semibold uppercase tracking-wide text-ink-2">
                                    <tr>
                                        <th className="px-4 py-3">Title</th>
                                        <th className="px-4 py-3">Type</th>
                                        <th className="px-4 py-3">Field</th>
                                        <th className="px-4 py-3">Deadline</th>
                                        <th className="px-4 py-3">Applications</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {page.data.map((o) => (
                                        <tr key={o.id}>
                                            <td className="min-w-48 px-4 py-4 font-semibold text-ink">
                                                <span className="user-text line-clamp-3" title={o.title}>{o.title}</span>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 text-ink">{typeLabel(o.type)}</td>
                                            <td className="user-text min-w-32 px-4 py-4 text-ink">{o.field}</td>
                                            <td className="whitespace-nowrap px-4 py-4 text-ink">{deadline(o)}</td>
                                            <td className="px-4 py-4 text-ink">{o.applications_count}</td>
                                            <td className="px-4 py-4">
                                                <StatusBadge status={o.status} />
                                            </td>
                                            <td className="px-4 py-4">{actions(o)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            </div>

                            {/* Cards on phones and tablets */}
                            <ul className="divide-y divide-line lg:hidden">
                                {page.data.map((o) => (
                                    <li key={o.id} className="p-4">
                                        <div className="flex items-start justify-between gap-3">
                                            <p className="user-text line-clamp-3 min-w-0 font-semibold text-ink" title={o.title}>{o.title}</p>
                                            <StatusBadge status={o.status} />
                                        </div>
                                        <p className="mt-1 text-[13px] text-ink-2">
                                            {typeLabel(o.type)} · {o.field}
                                        </p>
                                        <p className="mt-1 text-[13px] text-ink-2">
                                            Deadline {deadline(o)} · {o.applications_count} applications
                                        </p>
                                        <div className="mt-3">{actions(o)}</div>
                                    </li>
                                ))}
                            </ul>

                            <p className="border-t border-line px-4 py-3 text-[13px] text-ink-2">
                                Closed opportunities keep their applications and are hidden from student search.
                            </p>
                        </section>
                    )}
                </>
            )}
        </>
    );
}

function Stat({ label, value }) {
    return (
        <div className="rounded-xl border border-line bg-white p-6 shadow-card">
            <div className="text-[13px] text-ink-2">{label}</div>
            <p className="mt-3 text-3xl font-bold text-ink">{value}</p>
        </div>
    );
}
