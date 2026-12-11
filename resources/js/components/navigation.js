// Menu items for each role (used by the top navbar and the mobile bottom tab bar).
export const NAV_LINKS = {
    student: [
        { to: '/student/dashboard', label: 'Dashboard', icon: 'home' },
        { to: '/opportunities', label: 'Find Opportunities', short: 'Find', icon: 'search' },
        { to: '/student/applications', label: 'My Applications', short: 'Applications', icon: 'list' },
        { to: '/student/profile', label: 'My Profile', short: 'Profile', icon: 'user' },
    ],
    company: [
        { to: '/company/dashboard', label: 'Dashboard', icon: 'home' },
        { to: '/company/opportunities/new', label: 'Post Opportunity', short: 'Post', icon: 'plus' },
        { to: '/company/applications', label: 'Applications', icon: 'list' },
        { to: '/company/profile', label: 'Company Profile', short: 'Profile', icon: 'user' },
    ],
};

export const HOME_FOR_ROLE = {
    student: '/student/dashboard',
    company: '/company/dashboard',
};
