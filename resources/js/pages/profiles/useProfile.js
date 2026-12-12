import { useEffect, useState } from 'react';
import { api, readError } from '../../api/client';

/*
 * Loads a profile from `url`, keeps an editable copy in `form`,
 * and saves it back with PUT. Used by both profile pages.
 */
export default function useProfile(url, toForm) {
    const [saved, setSaved] = useState(null); // last version from the server
    const [form, setForm] = useState(null);
    const [loadError, setLoadError] = useState('');
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState({});
    const [notice, setNotice] = useState(null); // { type, text }

    useEffect(() => {
        let active = true;
        api('get', url)
            .then(({ data }) => {
                if (!active) return;
                setSaved(data);
                setForm(toForm(data));
            })
            .catch((error) => active && setLoadError(readError(error).message));
        return () => {
            active = false;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url]);

    function update(field, value) {
        setForm((f) => ({ ...f, [field]: value }));
        setNotice(null);
    }

    function reset() {
        setForm(toForm(saved));
        setErrors({});
        setNotice(null);
    }

    async function save(payload = form) {
        setSaving(true);
        setErrors({});
        setNotice(null);
        try {
            const { data } = await api('put', url, payload);
            setSaved(data);
            setForm(toForm(data));
            setNotice({ type: 'success', text: 'Your changes have been saved.' });
            return data;
        } catch (error) {
            const { message, errors } = readError(error);
            setErrors(errors);
            setNotice({ type: 'error', text: message });
            return null;
        } finally {
            setSaving(false);
        }
    }

    // First error for a field, for example err('skills') also finds 'skills.0'.
    function err(field) {
        const key = Object.keys(errors).find((k) => k === field || k.startsWith(field + '.'));
        return key ? errors[key][0] : undefined;
    }

    const dirty = saved && form && JSON.stringify(toForm(saved)) !== JSON.stringify(form);

    return { saved, setSaved, form, update, reset, save, saving, err, notice, loadError, dirty };
}
