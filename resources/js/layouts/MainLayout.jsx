import { Navigate, Outlet } from 'react-router-dom';
import Navbar from '../components/Navbar';
import BottomTabBar from '../components/BottomTabBar';
import { useAuth } from '../context/AuthContext';

// Frame for logged-in pages: navbar on top, content (1280 px wide, 32 px padding), bottom tabs on mobile.
export default function MainLayout() {
    const { user } = useAuth();
    if (!user) return <Navigate to="/login" replace />;

    return (
        <div className="min-h-screen">
            <Navbar />
            <main className="mx-auto w-full max-w-[1280px] px-4 pb-24 pt-8 sm:px-8 md:pb-12">
                <Outlet />
            </main>
            <BottomTabBar />
        </div>
    );
}
