import PageHeader from '../../components/PageHeader';
import Alert from '../../components/ui/Alert';
import Button from '../../components/ui/Button';
import Card from '../../components/ui/Card';
import StatusBadge from '../../components/ui/StatusBadge';
import { displayDate, useApplicationData } from './applications';

export default function MyApplications() {
    const { data, error, reload } = useApplicationData('/api/student/applications');
    return (
        <>
            <PageHeader title="My Applications" subtitle="Only your own applications are listed." />
            <div className="mb-5 flex flex-wrap items-center gap-2 rounded-xl border border-line bg-white p-4 shadow-card">
                <strong className="hidden md:inline">Status workflow</strong>
                <StatusBadge status="pending" /> → <StatusBadge status="under_review" /> →
                <StatusBadge status="accepted" /> or <StatusBadge status="rejected" />
            </div>
            {error ? (
                <Alert type="error">{error}<Button size="sm" variant="secondary" onClick={reload}>Retry</Button></Alert>
            ) : !data ? (
                <p role="status">Loading applications…</p>
            ) : !data.length ? (
                <Card title="No applications yet">
                    <Button to="/opportunities">Find Opportunities</Button>
                </Card>
            ) : (
                <table className="block w-full text-left md:table md:overflow-hidden md:rounded-xl md:bg-white md:shadow-card">
                    <thead className="hidden bg-subtle text-xs uppercase tracking-wide text-ink-2 md:table-header-group">
                        <tr>{['Opportunity', 'Company', 'Submitted', 'Last update', 'Status'].map((label) =>
                            <th key={label} scope="col" className="px-4 py-3">{label}</th>
                        )}</tr>
                    </thead>
                    <tbody className="block space-y-3 md:table-row-group md:space-y-0">
                        {data.map((item) => (
                            <tr key={item.id} className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 rounded-xl border border-line bg-white p-4 shadow-card md:table-row md:border-x-0 md:shadow-none">
                                <th scope="row" className="user-text wrap-anywhere md:p-4">{item.opportunity_title}</th>
                                <td className="user-text wrap-anywhere text-ink-2 md:p-4">{item.company_name}
                                    <span className="md:hidden"> · {displayDate(item.submitted_at)}</span>
                                </td>
                                <td className="hidden whitespace-nowrap p-4 md:table-cell">{displayDate(item.submitted_at)}</td>
                                <td className="hidden whitespace-nowrap p-4 md:table-cell">{displayDate(item.status_updated_at)}</td>
                                <td className="col-start-2 row-span-2 row-start-1 whitespace-nowrap md:p-4"><StatusBadge status={item.status} /></td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </>
    );
}
