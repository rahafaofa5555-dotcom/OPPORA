import axios from 'axios';

const client = axios.create({ headers: { Accept: 'application/json' } });

export async function readSession() {
    try {
        const { data } = await client.get('/auth/session');
        return data;
    } catch (error) {
        if (error.response?.status === 401) return null;
        throw error;
    }
}

// The name and email Google confirmed for a sign-up in progress, or null.
export async function readGooglePending() {
    try {
        const { data } = await client.get('/auth/google/pending');
        return data.data;
    } catch {
        return null;
    }
}

export async function postAuth(path, data, expectedStatus) {
    let response;
    try {
        response = await client.post(path, data);
    } catch (error) {
        if (error.response?.status !== 419) throw error;
        // Laravel rejected the POST before the controller ran. Get a fresh CSRF cookie and retry once.
        await readSession();
        response = await client.post(path, data);
    }

    if (response.status !== expectedStatus) {
        throw new Error('The authentication session changed. Reload the page and try again.');
    }

    return response.data;
}
