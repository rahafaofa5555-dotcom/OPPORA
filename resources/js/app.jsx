import './bootstrap';
import React from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Routes, Route, Navigate } from 'react-router-dom';

import { AuthProvider, useAuth } from './context/AuthContext';
import { ThemeProvider } from './context/ThemeContext';
import MainLayout from './layouts/MainLayout';
import AuthLayout from './layouts/AuthLayout';
import ProtectedRoute from './components/ProtectedRoute';
import GuestRoute from './components/GuestRoute';
import ComingSoon from './components/ComingSoon';
import { HOME_FOR_ROLE } from './components/navigation';

import NotFound from './pages/NotFound';
import StudentProfile from './pages/profiles/StudentProfile';
import CompanyProfile from './pages/profiles/CompanyProfile';
import CompanyDashboard from './pages/opportunities/CompanyDashboard';
import OpportunityForm from './pages/opportunities/OpportunityForm';
import FindOpportunities from './pages/opportunities/FindOpportunities';
import OpportunityDetails from './pages/opportunities/OpportunityDetails';
import MyApplications from './pages/applications/MyApplications';
import CompanyApplications from './pages/applications/CompanyApplications';

// "/" sends each user to the right place.
function Home() {
    const { user } = useAuth();
    return <Navigate to={user ? HOME_FOR_ROLE[user.role] : '/login'} replace />;
}

function App() {
    return (
        <Routes>
            <Route path="/" element={<Home />} />

            {/* Login / Register (Sabreen: feature/authentication) */}
            <Route element={<GuestRoute />}>
                <Route path="/login" element={<AuthLayout />} />
                <Route path="/register" element={<AuthLayout />} />
            </Route>

            <Route element={<MainLayout />}>
                {/* Student side (blue) */}
                <Route element={<ProtectedRoute role="student" />}>
                    <Route path="/student/dashboard" element={<ComingSoon title="Welcome back" subtitle="Here is where your applications stand." owner="Sabreen" />} />
                    <Route path="/opportunities" element={<FindOpportunities />} />
                    <Route path="/opportunities/:id" element={<OpportunityDetails />} />
                    <Route path="/student/applications" element={<MyApplications />} />
                    <Route path="/student/profile" element={<StudentProfile />} />
                </Route>

                {/* Company side (burgundy) */}
                <Route element={<ProtectedRoute role="company" />}>
                    <Route path="/company/dashboard" element={<CompanyDashboard />} />
                    <Route path="/company/opportunities/new" element={<OpportunityForm />} />
                    <Route path="/company/opportunities/:id/edit" element={<OpportunityForm />} />
                    <Route path="/company/applications" element={<CompanyApplications />} />
                    <Route path="/company/profile" element={<CompanyProfile />} />
                </Route>
            </Route>

            <Route path="*" element={<NotFound />} />
        </Routes>
    );
}

createRoot(document.getElementById('app')).render(
    <React.StrictMode>
        <BrowserRouter>
            <AuthProvider>
                <ThemeProvider>
                    <App />
                </ThemeProvider>
            </AuthProvider>
        </BrowserRouter>
    </React.StrictMode>
);
