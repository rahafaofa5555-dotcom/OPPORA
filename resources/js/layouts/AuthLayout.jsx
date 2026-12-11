import { Outlet } from 'react-router-dom';
import Logo from '../components/Logo';
import DevRoleSwitcher from '../components/DevRoleSwitcher';
import { useTheme } from '../context/ThemeContext';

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

// Login / register frame: coloured panel on the left, forms on the right.
// The panel follows the theme (blue for students, burgundy for companies).
export default function AuthLayout() {
    const { theme } = useTheme();
    const copy = COPY[theme];

    return (
        <div className="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
            <aside className="flex flex-col gap-8 bg-primary-dark px-8 py-10 text-white lg:px-10 lg:py-20">
                <Logo inverted />
                <div>
                    <h1 className="text-3xl font-bold leading-tight lg:text-4xl">{copy.title}</h1>
                    <p className="mt-4 text-base text-white/80">{copy.text}</p>
                </div>
            </aside>
            <main className="px-4 py-10 sm:px-8 lg:py-16">
                <Outlet />
            </main>
            {import.meta.env.DEV && <DevRoleSwitcher />}
        </div>
    );
}
