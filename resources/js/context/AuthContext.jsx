import { createContext, useContext, useState } from 'react';

/*
 * Shared login state for the whole app.
 * `user` is null for guests, or an object like { name, role: 'student' | 'company' }.
 *
 * TEMPORARY: until the real login API is ready (feature/authentication),
 * the user is kept in localStorage so we can test both roles.
 * Sabreen can replace login() and logout() with real API calls later;
 * the rest of the app only uses `user`, `login` and `logout`.
 */
const AuthContext = createContext(null);
const STORAGE_KEY = 'oppora_user';

export function AuthProvider({ children }) {
    const [user, setUser] = useState(() => {
        const saved = localStorage.getItem(STORAGE_KEY);
        return saved ? JSON.parse(saved) : null;
    });

    function login(userData) {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(userData));
        setUser(userData);
    }

    function logout() {
        localStorage.removeItem(STORAGE_KEY);
        setUser(null);
    }

    return (
        <AuthContext.Provider value={{ user, login, logout }}>
            {children}
        </AuthContext.Provider>
    );
}

export function useAuth() {
    return useContext(AuthContext);
}
