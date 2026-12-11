import { NavLink } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { NAV_LINKS } from './navigation';
import Icon from './Icon';

// Mobile bottom tab bar (390 × 844 frames). Hidden from the md breakpoint up.
export default function BottomTabBar() {
    const { user } = useAuth();

    return (
        <nav className="fixed inset-x-0 bottom-0 z-20 grid grid-cols-4 border-t border-line bg-white pb-[env(safe-area-inset-bottom)] md:hidden">
            {NAV_LINKS[user.role].map((l) => (
                <NavLink
                    key={l.to}
                    to={l.to}
                    className={({ isActive }) =>
                        'flex flex-col items-center gap-1 py-2 text-xs font-medium ' + (isActive ? 'text-primary' : 'text-muted')
                    }
                >
                    <Icon name={l.icon} />
                    {l.short ?? l.label}
                </NavLink>
            ))}
        </nav>
    );
}
