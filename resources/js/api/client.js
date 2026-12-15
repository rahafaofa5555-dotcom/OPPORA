import axios from 'axios';

/*
 * Small helper for the app's JSON endpoints (same Laravel session as login).
 * If Laravel answers 419 (stale CSRF token), it refreshes the cookie once and retries,
 * the same way the login form does.
 */
const client = axios.create({ headers: { Accept: 'application/json' } });

export async function api(method, url, data, responseType) {
    const request = { method, url, data, responseType };
    try {
        return (await client.request(request)).data;
    } catch (error) {
        if (error.response?.status !== 419) throw error;
        await client.get('/auth/session').catch(() => {});
        return (await client.request(request)).data;
    }
}

/** Turns an axios error into { message, errors } for forms. */
export function readError(error) {
    const { status, data } = error.response ?? {};
    if (status === 422) return { message: 'Check the highlighted fields and try again.', errors: data.errors ?? {} };
    if (status === 401) return { message: 'Your session has ended. Log in again to continue.', errors: {} };
    if (status === 403) return { message: 'You do not have access to this page.', errors: {} };
    return { message: 'Something went wrong. Please try again.', errors: {} };
}
