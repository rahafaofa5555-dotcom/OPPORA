import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { postAuth, readSession } from '../auth/requests';
import Button from '../components/ui/Button';

const AuthContext = createContext(null);

function displayUser(user) {
    return { ...user, name: user.full_name };
}

export function AuthProvider({ children }) {
    const [session, setSession] = useState(undefined);
    const [sessionError, setSessionError] = useState(false);
    const requestVersion = useRef(0);
    const sessionChannel = useRef(null);

    const refreshSession = useCallback(async () => {
        const version = ++requestVersion.current;
        try {
            const current = await readSession();
            if (version !== requestVersion.current) return;

            setSession(current ? {
                user: displayUser(current.user),
                checkAt: Date.now() + (current.expires_in + 1) * 1000,
            } : null);
            setSessionError(false);
        } catch {
            if (version === requestVersion.current) setSessionError(true);
        }
    }, []);

    useEffect(() => {
        void refreshSession();
        function handleVisibility() {
            if (!document.hidden) void refreshSession();
        }

        document.addEventListener('visibilitychange', handleVisibility);
        // Only signal a change. Laravel remains the source of the signed-in identity.
        const channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel('oppora-session') : null;
        sessionChannel.current = channel;
        if (channel) {
            channel.onmessage = () => {
                setSession((current) => current && { ...current, checking: true });
                void refreshSession();
            };
        }
        return () => {
            requestVersion.current++;
            channel?.close();
            sessionChannel.current = null;
            document.removeEventListener('visibilitychange', handleVisibility);
        };
    }, [refreshSession]);

    useEffect(() => {
        if (!session?.checkAt) return;
        const timeout = window.setTimeout(refreshSession, Math.max(0, session.checkAt - Date.now()));
        return () => window.clearTimeout(timeout);
    }, [refreshSession, session]);

    // Login and both registration forms end the same way: Laravel has signed the
    // user in, so adopt that session here and tell the other tabs.
    async function signIn(path, fields, expectedStatus) {
        const { user, redirect_to } = await postAuth(path, fields, expectedStatus);
        setSession({ user: displayUser(user) });
        sessionChannel.current?.postMessage('changed');
        void refreshSession();
        return redirect_to;
    }

    const login = (credentials) => signIn('/login', credentials, 200);
    const register = (fields, path = '/register') => signIn(path, fields, 201);

    async function logout() {
        try {
            await postAuth('/logout', {}, 204);
        } catch (error) {
            if (error.response?.status !== 401) throw error;
        }

        requestVersion.current++;
        setSession(null);
        setSessionError(false);
        sessionChannel.current?.postMessage('changed');
    }

    if (sessionError) {
        return (
            <main className="mx-auto max-w-md space-y-4 px-4 py-12">
                <p role="alert">Could not check your session. Please try again.</p>
                <Button type="button" onClick={refreshSession}>Retry</Button>
            </main>
        );
    }

    if (session === undefined) {
        return <main role="status" className="px-4 py-12 text-center text-ink-2">Checking your session…</main>;
    }

    return (
        <AuthContext.Provider value={{ user: session?.user ?? null, checking: session?.checking, login, register, logout, refreshSession }}>
            {children}
        </AuthContext.Provider>
    );
}

export function useAuth() {
    return useContext(AuthContext);
}
