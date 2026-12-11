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

import AuthPlaceholder from './pages/AuthPlaceholder';
import NotFound from './pages/NotFound';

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
                <Route element={<AuthLayout />}>
                    <Route path="/login" element={<AuthPlaceholder />} />
                    <Route path="/register" element={<AuthPlaceholder />} />
                </Route>
            </Route>

            <Route element={<MainLayout />}>
                {/* Student side (blue) */}
                <Route element={<ProtectedRoute role="student" />}>
                    <Route path="/student/dashboard" element={<ComingSoon title="Welcome back" subtitle="Here is where your applications stand." owner="Sabreen" />} />
                    <Route path="/opportunities" element={<ComingSoon title="Find opportunities" subtitle="Only open opportunities with a future deadline are shown." owner="Rahaf" />} />
                    <Route path="/opportunities/:id" element={<ComingSoon title="Opportunity details" owner="Rahaf" />} />
                    <Route path="/student/applications" element={<ComingSoon title="My Applications" owner="Sabreen" />} />
                    <Route path="/student/profile" element={<ComingSoon title="My Profile" subtitle="Companies see this profile and your CV when you apply." owner="Rahaf" />} />
                </Route>

                {/* Company side (burgundy) */}
                <Route element={<ProtectedRoute role="company" />}>
                    <Route path="/company/dashboard" element={<ComingSoon title="Opportunities" subtitle="Opportunities published by your company." owner="Rahaf" />} />
                    <Route path="/company/opportunities/new" element={<ComingSoon title="Post opportunity" owner="Rahaf" />} />
                    <Route path="/company/opportunities/:id/edit" element={<ComingSoon title="Edit opportunity" owner="Rahaf" />} />
                    <Route path="/company/applications" element={<ComingSoon title="Applications" owner="Sabreen" />} />
                    <Route path="/company/profile" element={<ComingSoon title="Company Profile" subtitle="Students see this information on each of your opportunities." owner="Rahaf" />} />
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
