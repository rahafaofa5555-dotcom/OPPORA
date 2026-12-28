import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import PageHeader from '../../components/PageHeader';
import Alert from '../../components/ui/Alert';
import Button from '../../components/ui/Button';
import Card from '../../components/ui/Card';
import StatusBadge from '../../components/ui/StatusBadge';
import { formatDate } from '../opportunities/options';
import { displayDate, useApplicationData } from './applications';
import ApplicantDetails from './ApplicantDetails';

export default function CompanyApplications() {
    const [params] = useSearchParams();
    const opportunity = params.get('opportunity');
    const applicant = params.get('application');
    if (!opportunity) return <OpportunityPicker />;
    if (!/^[1-9]\d*$/.test(opportunity)) return <Alert type="error">Invalid opportunity.</Alert>;
    return <Review key={opportunity} id={opportunity} selected={applicant} />;
}

function OpportunityPicker() {
    const { data, error, reload } = useApplicationData('/api/company/opportunities');
    return (
        <>
            <PageHeader title="Applications" subtitle="Select an opportunity to review its applicants." />
            {error ? <Retry message={error} retry={reload} /> : !data ? <p role="status">Loading opportunities…</p> :
                !data.length ? <Card title="No opportunities yet"><Button to="/company/opportunities/new">Post opportunity</Button></Card> :
                <div className="divide-y divide-line rounded-xl border border-line bg-white shadow-card">
                    {data.map((item) => (
                        <Link key={item.id} to={'?opportunity=' + item.id} className="focus-ring flex items-center justify-between gap-3 p-4 hover:bg-primary-light">
                            <span className="user-text min-w-0 wrap-anywhere"><strong>{item.title}</strong><br />Applications: {item.applications_count}</span>
                            <StatusBadge status={item.status} />
                        </Link>
                    ))}
                </div>
            }
        </>
    );
}

function Retry({ message, retry }) {
    return <Alert type="error">{message}<Button variant="secondary" onClick={retry}>Retry</Button></Alert>;
}

function Review({ id, selected }) {
    const base = '/api/company/opportunities/' + id;
    const offer = useApplicationData(base);
    const list = useApplicationData(base + '/applications');
    const [updates, setUpdates] = useState({});
    const [saving, setSaving] = useState(false);
    const back = '?opportunity=' + id;
    const rows = list.data;
    const current = selected ? rows?.find((row) => String(row.id) === selected) : rows?.[0];

    if (offer.error || list.error) return <Retry message={offer.error || list.error} retry={() => { offer.reload(); list.reload(); }} />;
    if (!offer.data || !rows) return <p role="status">Loading applications…</p>;

    return (
        <>
            <Link className="mb-4 inline-block font-semibold text-primary hover:underline" to={selected ? back : '/company/dashboard'}>
                ← {selected ? 'Applicants' : 'Dashboard'}
            </Link>
            <PageHeader title={offer.data.title + ' – Applications'}
                subtitle={rows.length + (rows.length === 1 ? ' application' : ' applications') + ' · Deadline ' + formatDate(offer.data.deadline)} />
            {!rows.length ? <Card title="No applications yet">Applications for this opportunity will appear here.</Card> : (
                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,4fr)]">
                    <section className={(selected ? 'hidden lg:block ' : '') + 'lg:rounded-xl lg:border lg:border-line lg:bg-white lg:p-5 lg:shadow-card'}>
                        <h2 className="mb-4 hidden text-lg font-semibold lg:block">Applicants</h2>
                        <table className="block w-full text-left lg:table">
                            <thead className="hidden bg-subtle text-xs uppercase tracking-wide text-ink-2 lg:table-header-group">
                                <tr>{['Student', 'Submitted', 'Status'].map((name) => <th key={name} className="p-3">{name}</th>)}</tr>
                            </thead>
                            <tbody className="block space-y-3 lg:table-row-group lg:space-y-0">
                                {rows.map((row) => {
                                    const active = row.id === current?.id;
                                    return (
                                        <tr key={row.id} className={'relative grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 rounded-xl border bg-white p-4 lg:table-row lg:border-x-0 ' +
                                            (active ? 'border-primary lg:border-line lg:bg-primary-light lg:shadow-[inset_3px_0_var(--primary)]' : 'border-line hover:bg-subtle')}>
                                            <td className="wrap-anywhere font-semibold lg:p-3">
                                                <Link className="after:absolute after:inset-0 focus:underline" aria-current={active ? 'true' : undefined}
                                                    to={back + '&application=' + row.id} onClick={(e) => { if (saving) e.preventDefault(); }}>
                                                    {row.applicant.full_name}
                                                </Link>
                                            </td>
                                            <td className="text-ink-2 lg:p-3"><span className="lg:hidden">Applied </span>{displayDate(row.submitted_at)}</td>
                                            <td className="col-start-2 row-span-2 row-start-1 whitespace-nowrap lg:p-3"><StatusBadge status={updates[row.id] ?? row.status} /></td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </section>
                    <div className={selected ? '' : 'hidden lg:block'}>
                        {current ? <ApplicantDetails key={current.id} id={current.id} saving={saving} setSaving={setSaving}
                            setUpdates={setUpdates} /> : <Alert type="error">This applicant is unavailable for this opportunity.</Alert>}
                    </div>
                </div>
            )}
        </>
    );
}
