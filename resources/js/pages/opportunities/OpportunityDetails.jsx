import { useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import Card from '../../components/ui/Card';
import Button from '../../components/ui/Button';
import Alert from '../../components/ui/Alert';
import Tag from '../../components/ui/Tag';
import { api } from '../../api/client';
import { typeLabel, formatDate, lines } from './options';
import { useAuth } from '../../context/AuthContext';
import StatusBadge from '../../components/ui/StatusBadge';
import { applicationError, useApplicationData } from '../applications/applications';

export default function OpportunityDetails() {
    const { id } = useParams();
    return <Details key={id} id={id} />;
}

function Details({ id }) {
    const { state } = useLocation();
    const { refreshSession } = useAuth();
    const offer = useApplicationData('/api/opportunities/' + id);
    const opportunity = offer.data;
    const { data: profile, error: profileError, reload } = useApplicationData('/api/student/profile');
    const tracking = useApplicationData('/api/student/applications');
    const [submitted, setSubmitted] = useState(null);
    const [saving, setSaving] = useState(false);
    const [failure, setFailure] = useState(null);
    const application = submitted || tracking.data?.find((item) => item.opportunity_id === opportunity?.id);

    async function apply() {
        if (saving || application || !profile?.cv || !tracking.data) return;
        setFailure(null);
        setSaving(true);
        try {
            const { data } = await api('post', '/api/student/applications', { opportunity_id: opportunity.id });
            setSubmitted(data);
        } catch (error) {
            const errors = error.response?.data?.errors;
            setFailure({ message: applicationError(error, refreshSession), cv: Boolean(errors?.cv) });
            if (errors?.opportunity_id) {
                tracking.reload();
                offer.reload();
            }
        } finally {
            setSaving(false);
        }
    }

    return (
        <>
            <Link to={'/opportunities' + (state?.search ?? '')} className="mb-4 inline-block text-sm font-semibold text-primary hover:underline">
                ← Back to results
            </Link>

            {offer.error && <Alert type="error">{offer.error === 'This item is no longer available.' ? 'This opportunity is closed or no longer available.' : offer.error}<Button variant="secondary" size="sm" onClick={offer.reload}>Retry</Button></Alert>}
            {application && <Alert><span>Application submitted · <StatusBadge status={application.status} /> <Link className="underline" to="/student/applications">My Applications</Link></span></Alert>}
            {failure && <Alert type="error"><span>{failure.message} {failure.cv && <Link className="underline" to="/student/profile">Replace CV on My Profile</Link>}</span></Alert>}
            {!opportunity && !offer.error && <p className="text-ink-2" role="status">Loading opportunity…</p>}

            {opportunity && (
                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <article className="min-w-0 rounded-xl border border-line bg-white p-6 shadow-card">
                        <h1 className="user-text text-2xl font-bold text-ink">{opportunity.title}</h1>
                        <p className="user-text mt-1 text-ink-2">
                            {opportunity.company.name}
                            {opportunity.company.location && ` · ${opportunity.company.location}`}
                        </p>
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Tag variant="primary">{typeLabel(opportunity.type)}</Tag>
                            <Tag>{opportunity.field}</Tag>
                            <Tag>Deadline: {formatDate(opportunity.deadline)}</Tag>
                        </div>

                        <Section title="Description">
                            <p className="user-text whitespace-pre-line text-ink-2">{opportunity.description}</p>
                        </Section>
                        <Section title="Requirements">
                            <Bullets text={opportunity.requirements} />
                        </Section>
                        <Section title="Responsibilities">
                            <Bullets text={opportunity.responsibilities} />
                        </Section>
                        {opportunity.company.description && (
                            <Section title={`About ${opportunity.company.name}`}>
                                <p className="user-text whitespace-pre-line text-ink-2">{opportunity.company.description}</p>
                            </Section>
                        )}
                    </article>

                    <Card title="Apply with your profile">
                        {profileError ? <Alert type="error">{profileError}<Button size="sm" onClick={reload}>Retry</Button></Alert> : profile ? (
                            <>
                                <dl className="hidden md:grid gap-3 text-sm">
                                    <Row label="Name" value={profile.full_name} />
                                    <Row label="University" value={profile.university || '—'} />
                                    <Row label="Major" value={profile.major || '—'} />
                                </dl>
                                {profile.cv ? (
                                    <div className="mt-4 flex items-center gap-4 rounded-xl border border-line bg-subtle p-4">
                                        <span className="flex h-12 w-10 shrink-0 items-end justify-center rounded border border-line bg-white pb-1 text-[10px] font-bold text-red-700">PDF</span>
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold text-ink" title={profile.cv.file_name}>{profile.cv.file_name}</p>
                                            <p className="text-[13px] text-ink-2">Attached from your profile</p>
                                        </div>
                                    </div>
                                ) : (
                                    <p className="mt-4 rounded-xl border border-dashed border-line-strong p-4 text-sm text-ink-2">
                                        You need a CV to apply.{' '}
                                        <Link to="/student/profile" className="font-semibold text-primary hover:underline">
                                            Upload it on My Profile
                                        </Link>
                                        .
                                    </p>
                                )}
                            </>
                        ) : (
                            <p className="text-sm text-ink-2">Loading your profile…</p>
                        )}
                        {tracking.error && <Alert type="error">{tracking.error}<Button size="sm" onClick={tracking.reload}>Retry</Button></Alert>}
                        <Button className="mt-4 w-full" onClick={apply}
                            disabled={saving || !!application || !profile?.cv || !tracking.data || failure?.cv}>
                            {saving ? 'Submitting…' : application ? 'Applied ✓' : !tracking.data && !tracking.error ? 'Checking applications…' : 'Apply'}
                        </Button>
                    </Card>
                </div>
            )}
        </>
    );
}

function Section({ title, children }) {
    return (
        <section className="mt-6">
            <h2 className="user-text mb-2 text-lg font-semibold text-ink">{title}</h2>
            {children}
        </section>
    );
}

function Bullets({ text }) {
    return (
        <ul className="list-disc space-y-1 pl-5 text-ink-2">
            {lines(text).map((l, i) => (
                <li key={i} className="user-text">{l}</li>
            ))}
        </ul>
    );
}

function Row({ label, value }) {
    return (
        <div className="flex justify-between gap-4">
            <dt className="shrink-0 text-ink-2">{label}</dt>
            <dd className="min-w-0 text-right text-ink">{value}</dd>
        </div>
    );
}
