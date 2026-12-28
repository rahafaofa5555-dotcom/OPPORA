import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import PageHeader from '../../components/PageHeader';
import Card from '../../components/ui/Card';
import Button from '../../components/ui/Button';
import FormField from '../../components/ui/FormField';
import Alert from '../../components/ui/Alert';
import { api, readError } from '../../api/client';
import { TYPES, FIELDS } from './options';
import { limitFor } from '../../limits';

const EMPTY = { title: '', type: 'internship', field: '', description: '', requirements: '', responsibilities: '', deadline: '' };

// Tomorrow as YYYY-MM-DD: the earliest deadline allowed (it must be in the future).
function tomorrow() {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    return [d.getFullYear(), String(d.getMonth() + 1).padStart(2, '0'), String(d.getDate()).padStart(2, '0')].join('-');
}

// FR-05 · Post Opportunity / Edit Opportunity (doc ref C-03)
export default function OpportunityForm() {
    const { id } = useParams(); // set when editing
    const editing = Boolean(id);
    const navigate = useNavigate();

    const [form, setForm] = useState(editing ? null : EMPTY);
    const [stored, setStored] = useState(EMPTY); // the saved text, which may predate the current limits
    const [loadError, setLoadError] = useState('');
    const [errors, setErrors] = useState({});
    const [notice, setNotice] = useState(null);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        if (!editing) {
            setForm(EMPTY);
            setStored(EMPTY);
            return;
        }
        api('get', `/api/company/opportunities/${id}`)
            .then(({ data }) => {
                if (data.status === 'closed') return setLoadError('This opportunity is closed and can no longer be edited.');
                const values = Object.fromEntries(Object.keys(EMPTY).map((k) => [k, data[k] ?? '']));
                setForm(values);
                setStored(values);
            })
            .catch((e) => setLoadError(e.response?.status === 404 ? 'This opportunity does not exist.' : readError(e).message));
    }, [id, editing]);

    function update(name, value) {
        setForm((f) => ({ ...f, [name]: value }));
        setErrors((e) => ({ ...e, [name]: undefined })); // the message goes away once the field is changed
    }
    const field = (name) => ({
        name,
        id: 'opp-' + name,
        value: form[name],
        onChange: (e) => update(name, e.target.value),
        error: errors[name]?.[0],
    });
    const limit = (name) => limitFor('opportunity_' + name, stored[name]);

    async function handleSubmit(e) {
        e.preventDefault();
        setSaving(true);
        setErrors({});
        setNotice(null);
        try {
            if (editing) await api('put', `/api/company/opportunities/${id}`, form);
            else await api('post', '/api/company/opportunities', form);
            navigate('/company/dashboard', { state: { saved: { title: form.title.trim(), action: editing ? 'updated' : 'published' } } });
        } catch (error) {
            const { message, errors } = readError(error);
            setErrors(errors);
            setNotice({ type: 'error', text: error.response?.data?.message && !Object.keys(errors).length ? error.response.data.message : message });
            setSaving(false);
        }
    }

    // Keep a field that is not in the list (for example "Other" typed earlier) selectable.
    const fields = form?.field && !FIELDS.includes(form.field) ? [form.field, ...FIELDS] : FIELDS;

    return (
        <>
            <Link to="/company/dashboard" className="mb-4 inline-block text-sm font-semibold text-primary hover:underline">
                ← Back to opportunities
            </Link>
            <PageHeader
                title={editing ? 'Edit opportunity' : 'Post opportunity'}
                subtitle={editing ? 'Changes are shown to students right away.' : 'Students can apply as soon as it is published, until the deadline.'}
            />

            {loadError && <Alert type="error">{loadError}</Alert>}
            {!form && !loadError && <p className="text-ink-2" role="status">Loading opportunity…</p>}

            {form && !loadError && (
                <Card className="max-w-4xl">
                    {notice && <Alert type={notice.type}>{notice.text}</Alert>}
                    <form onSubmit={handleSubmit} noValidate>
                        <fieldset disabled={saving} className="grid gap-5 sm:grid-cols-2">
                            <FormField label="Title" placeholder="e.g. Software Engineering Intern" maxLength={limit('title')} counter required className="sm:col-span-2" {...field('title')} />

                            <fieldset>
                                <legend className="mb-1.5 block text-[13px] font-semibold text-ink">Type</legend>
                                <div className="grid grid-cols-2 gap-1 rounded-lg bg-subtle p-1" role="radiogroup">
                                    {TYPES.map((t) => (
                                        <label
                                            key={t.value}
                                            className={
                                                'flex h-8 cursor-pointer items-center justify-center rounded-md text-sm font-semibold transition has-[:focus-visible]:ring-3 has-[:focus-visible]:ring-primary-light ' +
                                                (form.type === t.value ? 'bg-white text-primary shadow-card' : 'text-ink-2 hover:text-ink')
                                            }
                                        >
                                            <input type="radio" name="type" value={t.value} checked={form.type === t.value} onChange={() => update('type', t.value)} className="sr-only" />
                                            {t.label}
                                        </label>
                                    ))}
                                </div>
                                {errors.type && <p className="mt-1.5 text-[13px] text-red-700">{errors.type[0]}</p>}
                            </fieldset>

                            <FormField label="Field" as="select" required {...field('field')}>
                                <option value="">Choose a field</option>
                                {fields.map((f) => (
                                    <option key={f} value={f}>
                                        {f}
                                    </option>
                                ))}
                            </FormField>

                            <FormField
                                label="Description"
                                as="textarea"
                                rows={4}
                                maxLength={limit('description')}
                                counter
                                placeholder="What will the student work on?"
                                required
                                className="sm:col-span-2"
                                {...field('description')}
                            />
                            <FormField
                                label="Requirements (one per line)"
                                as="textarea"
                                rows={4}
                                maxLength={limit('requirements')}
                                counter
                                placeholder={'Third- or fourth-year student\nJava or Python; basic SQL'}
                                required
                                {...field('requirements')}
                            />
                            <FormField
                                label="Responsibilities (one per line)"
                                as="textarea"
                                rows={4}
                                maxLength={limit('responsibilities')}
                                counter
                                placeholder={'Implement and test REST endpoints\nWrite documentation'}
                                required
                                {...field('responsibilities')}
                            />
                            <FormField label="Application deadline" type="date" min={tomorrow()} required {...field('deadline')} />

                            <div className="flex gap-3 sm:col-span-2">
                                <Button type="submit" disabled={saving}>
                                    {saving ? 'Saving…' : editing ? 'Save changes' : 'Publish opportunity'}
                                </Button>
                                <Button variant="secondary" to="/company/dashboard">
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
