import PageHeader from '../../components/PageHeader';
import Card from '../../components/ui/Card';
import Button from '../../components/ui/Button';
import FormField from '../../components/ui/FormField';
import TagInput from '../../components/ui/TagInput';
import Alert from '../../components/ui/Alert';
import { useAuth } from '../../context/AuthContext';
import useProfile from './useProfile';
import CvCard from './CvCard';
import { LIMITS, MAX_TAGS, limitFor } from '../../limits';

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

// FR-03 · Manage Student Profile (doc ref UI-03)
export default function StudentProfile() {
    const { refreshSession } = useAuth();
    const { saved, setSaved, form, update, reset, save, saving, err, notice, loadError, dirty } = useProfile('/api/student/profile', toForm);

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
                                    maxLength={limitFor('full_name', saved.full_name)}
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
                                    maxLength={limitFor('university', saved.university)}
                                    error={err('university')}
                                />
                                <FormField
                                    label="Major"
                                    name="major"
                                    value={form.major}
                                    onChange={(e) => update('major', e.target.value)}
                                    placeholder="e.g. Software Engineering"
                                    list="majors"
                                    maxLength={limitFor('major', saved.major)}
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
                                        max={MAX_TAGS}
                                        maxLength={LIMITS.tag}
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
                                        max={MAX_TAGS}
                                        maxLength={LIMITS.tag}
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

                    <CvCard cv={saved.cv} onChange={(cv) => setSaved((p) => ({ ...p, cv }))} />
                </div>
            )}
        </>
    );
}
