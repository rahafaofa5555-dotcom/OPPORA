import { startTransition } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { useTheme } from '../context/ThemeContext';
import { HOME_FOR_ROLE } from './navigation';

// DEVELOPMENT ONLY: switch between guest, student and company to test the layout
// before real login exists. Only shown with `npm run dev`; remove once login works.
const TEST_USERS = {
    student: { name: 'Sara Ahmed', role: 'student' },
    company: { name: 'Omar Salem', company: 'NovaTech Solutions', role: 'company' },
};

export default function DevRoleSwitcher() {
    const { user, login, logout } = useAuth();
    const { setGuestTheme } = useTheme();
    const navigate = useNavigate();
    const current = user?.role ?? 'guest';

    function choose(role) {
        startTransition(() => {
            if (role === 'guest') {
                setGuestTheme('student');
                navigate('/login');
                logout();
            } else {
                login(TEST_USERS[role]);
                navigate(HOME_FOR_ROLE[role]);
            }
        });
    }

    return (
        <div className="fixed bottom-20 right-4 z-30 flex items-center gap-1 rounded-lg border border-amber-300 bg-amber-50 p-2 text-xs shadow md:bottom-4">
            <span className="px-1 font-medium text-amber-800">Test as:</span>
            {['guest', 'student', 'company'].map((role) => (
                <button
                    key={role}
                    onClick={() => choose(role)}
                    className={'rounded px-2 py-1 capitalize ' + (current === role ? 'bg-amber-500 text-white' : 'hover:bg-amber-100')}
                >
                    {role}
                </button>
            ))}
        </div>
    );
}
