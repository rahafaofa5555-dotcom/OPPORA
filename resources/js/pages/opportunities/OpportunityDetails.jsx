import { useEffect, useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import Card from '../../components/ui/Card';
import Button from '../../components/ui/Button';
import Alert from '../../components/ui/Alert';
import Tag from '../../components/ui/Tag';
import { api, readError } from '../../api/client';
import { typeLabel, formatDate, lines } from './options';

// FR-06 · Opportunity Details (doc ref S-04). The Apply button is wired up in feature/applications.
export default function OpportunityDetails() {
    const { id } = useParams();
    const { state } = useLocation(); // the search the student came from, if any
    const [opportunity, setOpportunity] = useState(null);
    const [profile, setProfile] = useState(null);
    const [error, setError] = useState('');

    useEffect(() => {
        setOpportunity(null);
        setError('');
        api('get', `/api/opportunities/${id}`)
            .then(({ data }) => setOpportunity(data))
            .catch((e) => setError(e.response?.status === 404 ? 'This opportunity is closed or no longer available.' : readError(e).message));
        api('get', '/api/student/profile')
            .then(({ data }) => setProfile(data))
            .catch(() => {});
    }, [id]);

    return (
        <>
            <Link to={'/opportunities' + (state?.search ?? '')} className="mb-4 inline-block text-sm font-semibold text-primary hover:underline">
                ← Back to results
            </Link>

            {error && <Alert type="error">{error}</Alert>}
            {!opportunity && !error && <p className="text-ink-2" role="status">Loading opportunity…</p>}

            {opportunity && (
                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <article className="rounded-xl border border-line bg-white p-6 shadow-card">
                        <h1 className="text-2xl font-bold text-ink">{opportunity.title}</h1>
                        <p className="mt-1 text-ink-2">
                            {opportunity.company.name}
                            {opportunity.company.location && ` · ${opportunity.company.location}`}
                        </p>
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Tag variant="primary">{typeLabel(opportunity.type)}</Tag>
                            <Tag>{opportunity.field}</Tag>
                            <Tag>Deadline: {formatDate(opportunity.deadline)}</Tag>
                        </div>

                        <Section title="Description">
                            <p className="whitespace-pre-line text-ink-2">{opportunity.description}</p>
                        </Section>
                        <Section title="Requirements">
                            <Bullets text={opportunity.requirements} />
                        </Section>
                        <Section title="Responsibilities">
                            <Bullets text={opportunity.responsibilities} />
                        </Section>
                        {opportunity.company.description && (
                            <Section title={`About ${opportunity.company.name}`}>
                                <p className="whitespace-pre-line text-ink-2">{opportunity.company.description}</p>
                            </Section>
                        )}
                    </article>

                    <Card title="Apply with your profile">
                        {profile ? (
                            <>
                                <dl className="grid gap-3 text-sm">
                                    <Row label="Name" value={profile.full_name} />
                                    <Row label="University" value={profile.university || '—'} />
                                    <Row label="Major" value={profile.major || '—'} />
                                </dl>
                                {profile.cv ? (
                                    <div className="mt-4 flex items-center gap-4 rounded-xl border border-line bg-subtle p-4">
                                        <span className="flex h-12 w-10 shrink-0 items-end justify-center rounded border border-line bg-white pb-1 text-[10px] font-bold text-red-700">PDF</span>
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold text-ink">{profile.cv.file_name}</p>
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
                        <Button className="mt-4 w-full" disabled>
                            Apply
                        </Button>
                        <p className="mt-3 text-[13px] text-muted">Applying will be available soon.</p>
                    </Card>
                </div>
            )}
        </>
    );
}

function Section({ title, children }) {
    return (
        <section className="mt-6">
            <h2 className="mb-2 text-lg font-semibold text-ink">{title}</h2>
            {children}
        </section>
    );
}

function Bullets({ text }) {
    return (
        <ul className="list-disc space-y-1 pl-5 text-ink-2">
            {lines(text).map((l, i) => (
                <li key={i}>{l}</li>
            ))}
        </ul>
    );
}

function Row({ label, value }) {
    return (
        <div className="flex justify-between gap-4">
            <dt className="text-ink-2">{label}</dt>
            <dd className="text-right text-ink">{value}</dd>
        </div>
    );
}
