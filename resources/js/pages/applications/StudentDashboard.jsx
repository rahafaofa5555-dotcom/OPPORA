import { Link } from 'react-router-dom';
import PageHeader from '../../components/PageHeader';
import Alert from '../../components/ui/Alert';
import Button from '../../components/ui/Button';
import Card from '../../components/ui/Card';
import StatusBadge from '../../components/ui/StatusBadge';
import { useAuth } from '../../context/AuthContext';
import { displayDate, useApplicationData } from './applications';

const statuses = ['pending', 'under_review', 'accepted', 'rejected'];

export default function StudentDashboard() {
    const { user } = useAuth();
    const firstName = user.name.trim().split(/\s+/)[0];

    return (
        <>
            <PageHeader
                title={<>Welcome back, <span className="text-primary wrap-anywhere">{firstName}</span></>}
                subtitle="Here is where your applications stand."
            />
            <Overview key={user.id} />
        </>
    );
}

function Overview() {
    const { data, error, reload } = useApplicationData('/api/student/applications');
    if (error) return <Retry message={error} retry={reload} />;
    if (!data) return <p role="status" className="text-ink-2">Loading applications…</p>;

    return (
        <>
            <dl className="grid grid-cols-2 gap-3 md:grid-cols-4 md:gap-6">
                {statuses.map((status) => (
                    <div key={status} className="rounded-xl border border-line bg-white p-3 shadow-card md:p-5 lg:p-6">
                        <dt><StatusBadge status={status} /></dt>
                        <dd className="mt-2 text-2xl font-bold md:mt-3 md:text-3xl">
                            {data.filter((application) => application.status === status).length}
                        </dd>
                    </div>
                ))}
            </dl>
            <Button to="/opportunities" className="mt-3 w-full md:hidden">Find opportunities</Button>
            <div className="mt-4 grid gap-6 md:mt-6 md:grid-cols-[minmax(0,2fr)_minmax(15rem,1fr)]">
                <RecentApplications applications={data} />
                <Card title="Quick actions" className="hidden md:block">
                    <div className="grid gap-3">
                        <Button to="/opportunities">Find opportunities</Button>
                        <Button to="/student/profile" variant="secondary">Update my profile</Button>
                    </div>
                    <h2 className="mb-3 mt-5 border-t border-line pt-5 text-lg font-semibold">Profile checklist</h2>
                    <ProfileChecklist />
                </Card>
            </div>
        </>
    );
}

function RecentApplications({ applications }) {
    // The student endpoint already orders submissions newest first.
    return (
        <section className="min-w-0 md:rounded-xl md:border md:border-line md:bg-white md:p-4 md:shadow-card">
            <div className="mb-3 flex items-center justify-between gap-2 md:px-2">
                <h2 className="font-semibold md:text-lg">Recent applications</h2>
                <Link className="font-semibold text-primary hover:underline" to="/student/applications">View all</Link>
            </div>
            {!applications.length ? (
                <p className="rounded-xl bg-white p-4 text-ink-2">No applications yet. Your recent applications will appear here.</p>
            ) : (
                <table className="block w-full text-left md:table">
                    <thead className="hidden bg-subtle text-xs uppercase tracking-wide text-ink-2 md:table-header-group">
                        <tr>
                            {['Opportunity', 'Company', 'Submitted', 'Status'].map((label) => (
                                <th key={label} scope="col" className="px-2 py-3 lg:px-3">{label}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="block space-y-3 md:table-row-group md:space-y-0">
                        {applications.slice(0, 3).map((item, index) => (
                            <tr key={item.id} className={(index === 2 ? 'hidden' : 'grid') +
                                ' grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 rounded-xl border border-line bg-white p-4 shadow-card md:table-row md:border-x-0 md:shadow-none'}>
                                <th scope="row" className="user-text wrap-anywhere font-semibold md:px-2 md:py-4 lg:px-3">{item.opportunity_title}</th>
                                <td className="user-text wrap-anywhere text-sm text-ink-2 md:px-2 lg:px-3">
                                    {item.company_name}
                                    <span className="md:hidden"> · {displayDate(item.submitted_at)}</span>
                                </td>
                                <td className="hidden px-2 md:table-cell lg:px-3">{displayDate(item.submitted_at)}</td>
                                <td className="col-start-2 row-span-2 row-start-1 whitespace-nowrap md:px-2 lg:px-3">
                                    <StatusBadge status={item.status} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </section>
    );
}

function ProfileChecklist() {
    const { data, error, reload } = useApplicationData('/api/student/profile');
    if (error) return <Retry message={error} retry={reload} />;
    if (!data) return <p role="status">Loading profile…</p>;

    const items = [
        ['University and major', data.university?.trim() && data.major?.trim()],
        ['Skills and interests', data.skills.length && data.interests.length],
        ['CV uploaded (required to apply)', data.cv],
    ];

    return (
        <ul className="space-y-3">
            {items.map(([label, complete]) => (
                <li key={label} className="flex items-start gap-2">
                    <span aria-hidden="true" className={'mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-sm border text-xs font-bold ' +
                        (complete ? 'border-primary bg-primary text-white' : 'border-line-strong')}>
                        {complete ? '✓' : ''}
                    </span>
                    <span><span className="sr-only">{complete ? 'Complete: ' : 'Incomplete: '}</span>{label}</span>
                </li>
            ))}
        </ul>
    );
}

function Retry({ message, retry }) {
    return <Alert type="error">{message}<Button size="sm" variant="secondary" onClick={retry}>Retry</Button></Alert>;
}
