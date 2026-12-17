// NFR-03 load test: search and filter with 1,000 opportunities and 50 concurrent users.
// Run locally against a production-mode copy (see docs/deployment.md):
//   k6 run -e BASE_URL=http://127.0.0.1:8000 -e STUDENT_PASSWORD=... tests/performance/search.js
// Requirement: 95% of search requests finish in under 2 seconds (with under 1% errors).
import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE_URL = (__ENV.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const PASSWORD = __ENV.STUDENT_PASSWORD;
const STUDENTS = Number(__ENV.STUDENT_COUNT || 50);
const VUS = Number(__ENV.VUS || 50);
const HOLD = __ENV.HOLD || '4m';

export const options = {
    scenarios: {
        search: {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: [
                { duration: '30s', target: VUS },
                { duration: HOLD, target: VUS },
                { duration: '30s', target: 0 },
            ],
        },
    },
    thresholds: {
        'http_req_duration{name:search}': ['p(95)<2000'],
        'http_req_failed{name:search}': ['rate<0.01'],
    },
    summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'max'],
};

const QUERIES = [
    'q=software',
    'q=intern&type[]=internship',
    'field=Data%20Science',
    'type[]=entry_level_job&field=Networking',
    'q=developer&page=2',
    '',
];

let signedIn = false;

export function setup() {
    if (!PASSWORD) {
        throw new Error('Set STUDENT_PASSWORD to the password printed by oppora:seed-performance.');
    }
}

function signIn() {
    const jar = http.cookieJar();
    http.get(`${BASE_URL}/login`, { tags: { name: 'login-page' } });
    const token = (jar.cookiesForURL(BASE_URL)['XSRF-TOKEN'] || [])[0];
    const number = String(((__VU - 1) % STUDENTS) + 1).padStart(2, '0');

    const response = http.post(
        `${BASE_URL}/login`,
        JSON.stringify({ email: `perf-student-${number}@example.test`, password: PASSWORD }),
        {
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': token ? decodeURIComponent(token) : '',
            },
            tags: { name: 'login' },
        },
    );

    signedIn = check(response, { 'signed in': (r) => r.status === 200 });
}

export default function () {
    if (!signedIn) {
        signIn();
        if (!signedIn) {
            sleep(5);
            return;
        }
    }

    const query = QUERIES[Math.floor(Math.random() * QUERIES.length)];
    const response = http.get(`${BASE_URL}/api/opportunities?${query}`, {
        headers: { Accept: 'application/json' },
        tags: { name: 'search' },
    });

    check(response, { 'search answered 200': (r) => r.status === 200 });
    sleep(1);
}
