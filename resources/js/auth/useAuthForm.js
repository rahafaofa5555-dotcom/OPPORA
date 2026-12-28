import { useRef, useState } from 'react';

export default function useAuthForm(submit) {
    const lock = useRef(false);
    const [pending, setPending] = useState(false);
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState('');
    // Counts finished submits, so a reCAPTCHA keyed by it gets a fresh checkbox after each one.
    const [attempt, setAttempt] = useState(0);

    async function handleSubmit(event) {
        event.preventDefault();
        if (lock.current) return;

        const form = event.currentTarget;
        const fields = Object.fromEntries(new FormData(form));
        lock.current = true;
        setPending(true);
        setErrors({});
        setMessage('');

        try {
            await submit(fields);
            form.reset();
        } catch (error) {
            const { status, data } = error.response ?? {};
            if (status === 422) {
                setErrors(data.errors ?? {});
                setMessage('Check the highlighted fields and try again.');
            } else if (status === 401) {
                setMessage(data.message ?? 'Unable to sign in.');
            } else if (status === 429) {
                setMessage(data?.message ?? 'Too many attempts. Please wait a minute and try again.');
            } else if (status === 419) {
                setMessage('Your security token expired. Reload the page and try again.');
            } else {
                setMessage('Unable to complete your request. Please try again.');
            }
        } finally {
            lock.current = false;
            setPending(false);
            setAttempt((count) => count + 1);
        }
    }

    return { handleSubmit, pending, errors, message, attempt };
}
