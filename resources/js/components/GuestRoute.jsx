import { Navigate, Outlet } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { HOME_FOR_ROLE } from './navigation';

// Login/register pages: a logged-in user is sent to their own dashboard instead.
export default function GuestRoute() {
    const { user } = useAuth();
    if (user) return <Navigate to={HOME_FOR_ROLE[user.role]} replace />;
    return <Outlet />;
}
