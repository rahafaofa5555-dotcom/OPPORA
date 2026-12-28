import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { api } from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import Alert from '../../components/ui/Alert';
import Button from '../../components/ui/Button';
import Card from '../../components/ui/Card';
import Tag from '../../components/ui/Tag';
import StatusBadge from '../../components/ui/StatusBadge';
import { applicationError, displayDate, useApplicationData } from './applications';

const transitions = {
    pending: [['under_review', 'Under Review']],
    under_review: [['accepted', 'Accepted'], ['rejected', 'Rejected']],
};

export default function ApplicantDetails({ id, saving, setSaving, setUpdates }) {
    const url = '/api/company/applications/' + id;
    const { data, error, reload } = useApplicationData(url);
    const { refreshSession } = useAuth();
    const [updated, setUpdated] = useState(null);
    const [choice, setChoice] = useState('');
    const [notice, setNotice] = useState(null);
    const application = updated ?? data;
    const status = application?.status;

    useEffect(() => {
        if (status) setUpdates((previous) => ({ ...previous, [id]: status }));
    }, [id, status, setUpdates]);

    async function save(event) {
        event.preventDefault();
        if (!choice || saving) return;
        setSaving(true);
        setNotice(null);
        try {
            const response = await api('patch', url + '/status', { status: choice });
            setUpdated(response.data);
            setChoice('');
            setNotice({ type: 'success', message: 'Status saved.' });
        } catch (e) {
            const code = e.response?.status;
            const message = code === 409 ? 'This application changed. Check the latest status before deciding.' : applicationError(e, refreshSession);
            setNotice({ type: 'error', message });
            if ([409, 422, 403, 404].includes(code)) {
                setUpdated(null);
                setChoice('');
                reload();
            }
        } finally {
            setSaving(false);
        }
    }

    if (error) return <Alert type="error">{error}<Button onClick={reload}>Retry</Button></Alert>;
    if (!data) return <p role="status">Loading applicant…</p>;
    const person = data.applicant;
    const options = transitions[status];

    return (
        <Card title={person.full_name} className="wrap-anywhere">
            <p className="user-text text-ink-2">{[person.university, person.major].filter(Boolean).join(' · ') || 'Education not provided'}</p>
            <p className="mt-1 text-ink-2">Applied {displayDate(data.submitted_at)}</p>
            <div aria-label="Skills" className="my-3 flex flex-wrap gap-2">
                {person.skills.length ? person.skills.map((name) => <Tag variant="primary" key={name}>{name}</Tag>) : 'No skills listed'}
            </div>
            <p className="user-text text-ink-2">Interests: {person.interests.join(', ') || 'None listed'}</p>
            <CvDownload url={person.cv_url} />
            <form onSubmit={save} className="mt-5 border-t border-line pt-5">
                <h3 className="mb-2 text-lg font-semibold">{options ? 'Update status' : 'Final status'}</h3>
                <div className="mb-4 flex flex-wrap items-center gap-2 text-ink-2">
                    Current <StatusBadge status={status} /> <span>since {displayDate(application.status_updated_at)}</span>
                </div>
                {notice && <Alert type={notice.type}>{notice.message}</Alert>}
                {options && (
                    <fieldset disabled={saving} className="space-y-2">
                        <legend className="sr-only">Choose the next application status</legend>
                        {options.map(([value, label]) => (
                            <label key={value} className={'flex cursor-pointer items-center gap-3 rounded-lg border px-3 py-2.5 ' +
                                (choice === value ? 'border-primary bg-primary-light font-semibold' : 'border-line')}>
                                <input type="radio" className="accent-primary" name="status" value={value}
                                    checked={choice === value} onChange={() => setChoice(value)} />
                                {label}
                            </label>
                        ))}
                        <Button type="submit" className="mt-3 w-full lg:w-auto" disabled={!choice || saving}>
                            {saving ? 'Saving…' : 'Save status'}
                        </Button>
                    </fieldset>
                )}
            </form>
        </Card>
    );
}

function CvDownload({ url }) {
    const { refreshSession } = useAuth();
    const active = useRef(false);
    useLayoutEffect(() => {
        active.current = true;
        return () => { active.current = false; };
    }, []);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    async function download() {
        if (busy) return;
        setError('');
        setBusy(true);
        try {
            const pdf = await api('get', url, undefined, 'blob');
            if (!active.current) return;
            if (pdf.type !== 'application/pdf') throw new Error('Invalid PDF response');
            const link = document.createElement('a');
            link.href = URL.createObjectURL(pdf);
            link.download = 'Applicant-CV.pdf';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 60000);
        } catch (e) {
            if (active.current) setError(e.response?.status === 404 ? 'The applicant’s CV is unavailable.' : applicationError(e, refreshSession));
        } finally {
            setBusy(false);
        }
    }

    return (
        <>
            <div className="my-4 flex flex-wrap items-center gap-3 rounded-lg border border-line bg-subtle p-3">
                <span className="rounded border border-line bg-white px-1 py-2 text-xs font-bold text-red-700">PDF</span>
                <strong className="flex-1">Applicant CV</strong>
                <Button variant="secondary" size="sm" disabled={busy} onClick={download}>{busy ? 'Loading…' : 'Download'}</Button>
            </div>
            {error && <Alert type="error">{error}</Alert>}
        </>
    );
}
