import { useLocation } from 'react-router-dom';
import Logo from '../components/Logo';
import { useTheme } from '../context/ThemeContext';
import Login from '../pages/Login';
import Register from '../pages/Register';

const COPY = {
    student: {
        title: 'Find internships and entry-level jobs in one place.',
        text: 'Build your profile once, apply with your CV, and track every application.',
    },
    company: {
        title: 'Reach students and manage applications in one place.',
        text: 'Post internships and entry-level jobs, review applicants, and update their status.',
    },
};

// Login / register frame: coloured panel on the left, the page's form on the right.
// The panel follows the theme (blue for students, burgundy for companies).
export default function AuthLayout() {
    const { theme } = useTheme();
    const { pathname } = useLocation();
    const isLogin = pathname.toLowerCase().replace(/\/$/, '') === '/login';
    const copy = COPY[theme];

    return (
        <div className="grid min-h-screen grid-rows-[auto_1fr] lg:grid-cols-[minmax(0,9fr)_minmax(0,16fr)] lg:grid-rows-[1fr]">
            <aside className="flex flex-col gap-4 bg-primary-dark px-5 py-6 text-white sm:px-8 lg:gap-6 lg:px-12 lg:py-14">
                <Logo inverted />
                <div>
                    <h1 className="text-2xl font-bold leading-tight lg:text-3xl">{copy.title}</h1>
                    <p className="mt-2 text-sm text-white/80 lg:mt-3 lg:text-base">{copy.text}</p>
                </div>
            </aside>
            <main className="px-4 py-6 sm:px-8 lg:px-10 lg:py-12">
                {/* One form per page: /login and /register link to each other. */}
                {isLogin ? <Login /> : <Register />}
            </main>
        </div>
    );
}
