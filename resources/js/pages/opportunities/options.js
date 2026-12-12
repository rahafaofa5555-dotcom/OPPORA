// Shared values for the opportunity pages (company and student side).

export const TYPES = [
    { value: 'internship', label: 'Internship' },
    { value: 'entry_level_job', label: 'Entry-Level Job' },
];

export const FIELDS = [
    'Software Engineering',
    'Computer Science',
    'Information Systems',
    'Networking',
    'Cybersecurity',
    'Data Science',
    'Electrical Engineering',
    'Business Administration',
    'Accounting and Finance',
    'Marketing',
    'Other',
];

export function typeLabel(type) {
    return TYPES.find((t) => t.value === type)?.label ?? type;
}

// "2026-03-15" -> "15 Mar 2026" (read as a calendar date, not shifted by time zone).
export function formatDate(date) {
    const [y, m, d] = date.split('-').map(Number);
    return new Date(y, m - 1, d).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
}

export function isPast(date) {
    const [y, m, d] = date.split('-').map(Number);
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    return new Date(y, m - 1, d) < today;
}

// Requirements and responsibilities are typed one per line; show them as bullet points.
export function lines(text) {
    return (text ?? '')
        .split('\n')
        .map((l) => l.replace(/^\s*[-•*]\s*/, '').trim())
        .filter(Boolean);
}
