import { useRef, useState } from 'react';
import { Link, NavLink, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { NAV_LINKS, HOME_FOR_ROLE } from './navigation';
import Logo from './Logo';

function initials(name = '') {
    return name
        .split(' ')
        .map((w) => w[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}

// Desktop tab: theme colour + 3 px underline when active.
function tabClass({ isActive }) {
    return (
        'relative flex h-16 items-center px-2 text-sm leading-tight font-medium wrap-normal transition lg:px-4 lg:text-[15px] ' +
        (isActive
            ? 'text-primary after:absolute after:inset-x-0 after:bottom-0 after:h-[3px] after:bg-primary'
            : 'text-ink-2 hover:text-ink')
    );
}

// Top navbar (64 px) for logged-in students and company representatives.
export default function Navbar() {
    const { user, logout } = useAuth();
    const navigate = useNavigate();
    const links = NAV_LINKS[user.role];
    const logoutLock = useRef(false);
    const [loggingOut, setLoggingOut] = useState(false);
    const [logoutError, setLogoutError] = useState('');

    async function handleLogout() {
        if (logoutLock.current) return;
        logoutLock.current = true;
        setLoggingOut(true);
        setLogoutError('');
        try {
            await logout();
            navigate('/login', { replace: true });
        } catch {
            setLogoutError('Could not log out. Please try again.');
        } finally {
            logoutLock.current = false;
            setLoggingOut(false);
        }
    }

    return (
        <header className="sticky top-0 z-20 border-b border-line bg-white">
            <nav className="mx-auto flex h-16 max-w-[1280px] items-center gap-3 px-4 sm:px-8 lg:gap-6">
                <Link to={HOME_FOR_ROLE[user.role]} className="flex shrink-0 items-center gap-3">
                    <Logo />
                    <span className="rounded-full bg-primary-light px-2.5 py-0.5 text-[13px] font-semibold capitalize text-primary">
                        {user.role}
                    </span>
                </Link>

                {/* Tabs (desktop only; mobile uses the bottom tab bar) */}
                <div className="hidden items-center md:flex lg:ml-4">
                    {links.map((l) => (
                        <NavLink key={l.to} to={l.to} className={tabClass}>
                            {l.label}
                        </NavLink>
                    ))}
                </div>

                <div className="ml-auto flex min-w-0 items-center gap-2 lg:gap-3">
                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-light text-sm font-bold text-primary">
                        {initials(user.name)}
                    </span>
                    {/* One line; the full name is in the tooltip and on the profile page. */}
                    <span className="user-text hidden min-w-0 max-w-64 truncate text-sm text-ink-2 lg:inline" title={user.name + (user.company ? ` · ${user.company}` : '')}>
                        {user.name}
                        {user.company && ` · ${user.company}`}
                    </span>
                    <button type="button" onClick={handleLogout} disabled={loggingOut} className="shrink-0 whitespace-nowrap text-sm text-ink-2 underline underline-offset-4 hover:text-ink disabled:opacity-60">
                        {loggingOut ? 'Logging out…' : 'Log out'}
                    </button>
                </div>
            </nav>
            {logoutError && <p role="alert" className="mx-auto max-w-[1280px] px-4 pb-2 text-right text-sm text-red-700 sm:px-8">{logoutError}</p>}
        </header>
    );
}
