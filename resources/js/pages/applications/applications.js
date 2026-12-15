import { useEffect, useState } from 'react';
import { api, readError } from '../../api/client';
import { useAuth } from '../../context/AuthContext';

export function displayDate(timestamp) {
    return new Date(timestamp).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function applicationError(error, refreshSession) {
    const status = error.response?.status;
    if (status === 401 || status === 419) void refreshSession();
    if (status === 404) return 'This item is no longer available.';
    const { message, errors } = readError(error);
    return Object.values(errors).flat()[0] || message;
}

// Discard late responses when the user switches opportunities or applicants.
export function useApplicationData(url) {
    const { refreshSession } = useAuth();
    const [result, setResult] = useState(null);
    const [revision, setRevision] = useState(0);

    useEffect(() => {
        if (!url) return;
        let active = true;
        api('get', url)
            .then(({ data }) => {
                if (active) setResult({ url, revision, data });
            })
            .catch((error) => {
                if (active) setResult({ url, revision, error: applicationError(error, refreshSession) });
            });
        return () => { active = false; };
    }, [url, revision, refreshSession]);

    const current = result?.url === url && result?.revision === revision ? result : null;
    return {
        data: current?.data,
        error: current?.error,
        reload: () => setRevision((value) => value + 1),
    };
}
