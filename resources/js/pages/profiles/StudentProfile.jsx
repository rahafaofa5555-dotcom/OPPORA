import PageHeader from '../../components/PageHeader';
import Card from '../../components/ui/Card';
import Button from '../../components/ui/Button';
import FormField from '../../components/ui/FormField';
import TagInput from '../../components/ui/TagInput';
import Alert from '../../components/ui/Alert';
import { useAuth } from '../../context/AuthContext';
import useProfile from './useProfile';

const MAJORS = [
    'Software Engineering',
    'Computer Science',
    'Information Systems',
    'Networking',
    'Data Science',
    'Electrical Engineering',
    'Business Administration',
];

const toForm = (p) => ({
    full_name: p.full_name ?? '',
    university: p.university ?? '',
    major: p.major ?? '',
    skills: p.skills ?? [],
    interests: p.interests ?? [],
});

function formatDate(iso) {
    return new Date(iso).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

// FR-03 · Manage Student Profile (doc ref UI-03)
export default function StudentProfile() {
    const { refreshSession } = useAuth();
    const { saved, form, update, reset, save, saving, err, notice, loadError, dirty } = useProfile('/api/student/profile', toForm);

    async function handleSubmit(e) {
        e.preventDefault();
        const data = await save();
        if (data) refreshSession(); // the navbar shows the (possibly new) name
    }

    return (
        <>
            <PageHeader title="My Profile" subtitle="Companies see this profile and your CV when you apply." />

            {loadError && <Alert type="error">{loadError}</Alert>}
            {!form && !loadError && <p className="text-ink-2" role="status">Loading your profile…</p>}

            {form && (
                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <Card title="Academic information">
                        {notice && <Alert type={notice.type}>{notice.text}</Alert>}
                        <form onSubmit={handleSubmit} noValidate>
                            <fieldset disabled={saving} className="grid gap-5 sm:grid-cols-2">
                                <FormField
                                    label="Full name"
                                    name="full_name"
                                    value={form.full_name}
                                    onChange={(e) => update('full_name', e.target.value)}
                                    maxLength={255}
                                    required
                                    error={err('full_name')}
                                />
                                <FormField label="Email" name="email" value={saved.email} readOnly className="[&_input]:bg-subtle [&_input]:text-ink-2" />
                                <FormField
                                    label="University"
                                    name="university"
                                    value={form.university}
                                    onChange={(e) => update('university', e.target.value)}
                                    placeholder="e.g. University of Tripoli"
                                    maxLength={255}
                                    error={err('university')}
                                />
                                <FormField
                                    label="Major"
                                    name="major"
                                    value={form.major}
                                    onChange={(e) => update('major', e.target.value)}
                                    placeholder="e.g. Software Engineering"
                                    list="majors"
                                    maxLength={255}
                                    error={err('major')}
                                />
                                <datalist id="majors">
                                    {MAJORS.map((m) => (
                                        <option key={m} value={m} />
                                    ))}
                                </datalist>

                                <div className="sm:col-span-2">
                                    <TagInput
                                        id="skills"
                                        label="Skills"
                                        value={form.skills}
                                        onChange={(v) => update('skills', v)}
                                        placeholder="+ Add skill"
                                        error={err('skills')}
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <TagInput
                                        id="interests"
                                        label="Interests"
                                        variant="neutral"
                                        value={form.interests}
                                        onChange={(v) => update('interests', v)}
                                        placeholder="+ Add interest"
                                        error={err('interests')}
                                    />
                                </div>

                                <div className="flex gap-3 sm:col-span-2">
                                    <Button type="submit" disabled={saving || !dirty}>
                                        {saving ? 'Saving…' : 'Save changes'}
                                    </Button>
                                    <Button type="button" variant="secondary" onClick={reset} disabled={saving || !dirty}>
                                        Cancel
                                    </Button>
                                </div>
                            </fieldset>
                        </form>
                    </Card>

                    <Card title="CV">
                        {saved.cv ? (
                            <div className="flex items-center gap-4 rounded-xl border border-line bg-subtle p-4">
                                <span className="flex h-12 w-10 items-end justify-center rounded border border-line bg-white pb-1 text-[10px] font-bold text-red-700">PDF</span>
                                <div className="min-w-0">
                                    <p className="truncate font-semibold text-ink">{saved.cv.file_name}</p>
                                    <p className="text-[13px] text-ink-2">
                                        {saved.cv.file_size_kb} KB · uploaded {formatDate(saved.cv.uploaded_at)}
                                    </p>
                                </div>
                            </div>
                        ) : (
                            <p className="rounded-xl border border-dashed border-line-strong p-6 text-center text-ink-2">
                                No CV uploaded yet.
                            </p>
                        )}
                        {/* Upload, view and replace: feature/cv-management */}
                        <p className="mt-3 text-[13px] text-muted">Uploading and replacing your CV is coming soon.</p>
                    </Card>
                </div>
            )}
        </>
    );
}
