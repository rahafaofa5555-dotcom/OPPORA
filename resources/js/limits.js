/*
 * Character limits for the forms. Keep these equal to app/Support/TextLimits.php:
 * tests/Feature/TextLimitsTest.php fails if the two files differ.
 * docs/long-text.md explains why each limit was chosen.
 */
export const LIMITS = {
    full_name: 100,
    email: 254,
    company_name: 120,
    industry: 100,
    location: 150,
    website: 255,
    company_description: 2000,
    university: 150,
    major: 100,
    tag: 50,
    opportunity_title: 150,
    opportunity_field: 100,
    opportunity_description: 5000,
    opportunity_requirements: 3000,
    opportunity_responsibilities: 3000,
    search: 100,
};

export const MAX_TAGS = 30;

/** The limit for a field, widened to fit text saved before the limit was lowered (as the server does). */
export function limitFor(key, stored) {
    return Math.max(LIMITS[key], typeof stored === 'string' ? stored.length : 0);
}
