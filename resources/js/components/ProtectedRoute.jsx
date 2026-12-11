import { Navigate, Outlet } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { HOME_FOR_ROLE } from './navigation';

// Only lets a user of the given role open the pages inside it (FR-02: each role uses only its own pages).
export default function ProtectedRoute({ role }) {
    const { user } = useAuth();

    if (!user) return <Navigate to="/login" replace />;
    if (role && user.role !== role) return <Navigate to={HOME_FOR_ROLE[user.role]} replace />;

    return <Outlet />;
}
