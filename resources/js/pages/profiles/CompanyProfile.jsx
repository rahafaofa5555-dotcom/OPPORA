import PageHeader from '../../components/PageHeader';
import Card from '../../components/ui/Card';
import Button from '../../components/ui/Button';
import FormField from '../../components/ui/FormField';
import Alert from '../../components/ui/Alert';
import useProfile from './useProfile';
import { limitFor } from '../../limits';

const INDUSTRIES = [
    'Information Technology',
    'Software Development',
    'Telecommunications',
    'Banking and Finance',
    'Oil and Gas',
    'Engineering',
    'Healthcare',
    'Education',
    'Government',
    'Consulting',
    'Other',
];

const toForm = (p) => ({
    name: p.name ?? '',
    industry: p.industry ?? '',
    location: p.location ?? '',
    website: p.website ?? '',
    description: p.description ?? '',
});

// FR-04 · Manage Company Profile
export default function CompanyProfile() {
    const { saved, form, update, reset, save, saving, err, notice, loadError, dirty } = useProfile('/api/company/profile', toForm);

    function handleSubmit(e) {
        e.preventDefault();
        save();
    }

    // Keep an industry that isn't in the list (for example typed in earlier) selectable.
    const industries = form?.industry && !INDUSTRIES.includes(form.industry) ? [form.industry, ...INDUSTRIES] : INDUSTRIES;
    const field = (name) => ({ name, value: form[name], onChange: (e) => update(name, e.target.value), error: err(name) });

    return (
        <>
            <PageHeader title="Company Profile" subtitle="Students see this information on each of your opportunities." />

            {loadError && <Alert type="error">{loadError}</Alert>}
            {!form && !loadError && <p className="text-ink-2" role="status">Loading company profile…</p>}

            {form && (
                <Card className="max-w-4xl">
                    {notice && <Alert type={notice.type}>{notice.text}</Alert>}
                    <form onSubmit={handleSubmit} noValidate>
                        <fieldset disabled={saving} className="grid gap-5 sm:grid-cols-2">
                            <FormField label="Company name" maxLength={limitFor('company_name', saved.name)} counter required {...field('name')} />
                            <FormField label="Industry" as="select" {...field('industry')}>
                                <option value="">Choose an industry</option>
                                {industries.map((i) => (
                                    <option key={i} value={i}>
                                        {i}
                                    </option>
                                ))}
                            </FormField>
                            <FormField label="Location" placeholder="e.g. Tripoli, Libya" maxLength={limitFor('location', saved.location)} {...field('location')} />
                            <FormField label="Website" placeholder="www.example.com" maxLength={limitFor('website', saved.website)} inputMode="url" {...field('website')} />
                            <FormField
                                label="Description"
                                as="textarea"
                                rows={4}
                                maxLength={limitFor('company_description', saved.description)}
                                counter
                                placeholder="What does your company do?"
                                className="sm:col-span-2"
                                {...field('description')}
                            />
                            <FormField
                                label="Representative"
                                name="representative"
                                value={`${saved.representative.full_name} · ${saved.representative.email}`}
                                readOnly
                                className="[&_input]:bg-subtle [&_input]:text-ink-2"
                            />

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
            )}
        </>
    );
}
