import { useState } from 'react';
import { Navigate, Outlet, useLocation } from 'react-router-dom';
import Navbar from '../components/Navbar';
import BottomTabBar from '../components/BottomTabBar';
import { useAuth } from '../context/AuthContext';

// Frame for logged-in pages: navbar on top, content (1280 px wide, 32 px padding), bottom tabs on mobile.
export default function MainLayout() {
    const { user, checking } = useAuth();
    const { pathname, search } = useLocation();
    const [pageOwner, setPageOwner] = useState(user?.id);
    if (checking) return <main role="status" className="py-12 text-center text-ink-2">Checking your session…</main>;
    if (!user) return <Navigate to="/login" replace />;

    if (pageOwner !== user.id) {
        // The company selection also lives in the URL, outside the keyed page tree.
        if (pathname === '/company/applications' && search) {
            return <Navigate to="/company/applications" replace />;
        }
        setPageOwner(user.id);
    }

    return (
        <div key={user.id} className="min-h-screen">
            <Navbar />
            <main className="mx-auto w-full max-w-[1280px] px-4 pb-24 pt-8 sm:px-8 md:pb-12">
                <Outlet />
            </main>
            <BottomTabBar />
        </div>
    );
}
