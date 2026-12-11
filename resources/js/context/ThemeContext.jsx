import { createContext, useContext, useEffect, useState } from 'react';
import { useAuth } from './AuthContext';

/*
 * Chooses the colour theme: 'student' (blue) or 'company' (burgundy).
 * Logged-in users get their role's theme. On the login/register pages,
 * call setGuestTheme('company') when "Company Representative" is chosen.
 */
const ThemeContext = createContext(null);

export function ThemeProvider({ children }) {
    const { user } = useAuth();
    const [guestTheme, setGuestTheme] = useState('student');
    const theme = user?.role ?? guestTheme;

    useEffect(() => {
        document.documentElement.dataset.theme = theme;
    }, [theme]);

    return <ThemeContext.Provider value={{ theme, setGuestTheme }}>{children}</ThemeContext.Provider>;
}

export function useTheme() {
    return useContext(ThemeContext);
}
