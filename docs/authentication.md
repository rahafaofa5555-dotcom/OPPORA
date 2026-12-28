# Authentication

The React login and registration forms use Laravel's existing same-origin `web` session guard. Axios sends the current `XSRF-TOKEN` cookie as `X-XSRF-TOKEN` on POST. A `419` response triggers one session request to refresh the CSRF cookie and one retry. Browser form submissions use Laravel's existing CSRF and session behavior.

| Method and path | Route name | Access and result |
| --- | --- | --- |
| GET `/login` | `login` | Public. Serves the React login page. |
| POST `/register` | `register.store` | Guest. Requires `full_name`, `email`, `password`, and `role`. Requires `company_name` for company representatives. Returns 201 with `user` and `redirect_to`, and the new user is signed in. |
| POST `/login` | `login.store` | Guest. Accepts `email` and `password`. Returns 200 with `user` and `redirect_to`. |
| GET `/auth/session` | `auth.session` | Authenticated. Returns 200 with `user` and `expires_in` (seconds), or 401 for guests making a JSON request. |
| POST `/logout` | `logout` | Authenticated. No fields. Returns 204. |
| GET `/student/dashboard` | `student.dashboard` | Student only. Serves the existing React dashboard shell. |
| GET `/company/dashboard` | `company.dashboard` | Company only. Serves the existing React dashboard shell. |

Registration creates the account and role profile in one transaction. Only after that transaction commits is the user signed in, with a new session ID (preventing session fixation), and sent to their role's dashboard. A failed registration (invalid fields, duplicate email, a failed profile insert, a missing CSRF token or reCAPTCHA) signs nobody in. A browser form submission gets a 303 redirect to the dashboard. Character limits for each field are listed in `docs/long-text.md`. JSON requests get 422 and field errors for invalid input, 401 for failed credentials or a missing session, 403 for the wrong role, and 419 for a missing or stale CSRF token. Non-JSON submissions retain Laravel's redirects and session errors. An authenticated user submitting to a guest-only route receives a redirect. Apply `['auth:web', 'role:student']` or `['auth:web', 'role:company']` to role-specific Laravel web routes.

The React auth context requests the session on load and when the page becomes visible. The passive endpoint returns only the user ID, full name, role, and remaining inactivity time. Its successful response is private and non-cacheable. React schedules a server check at expiry and clears its UI state when Laravel returns 401. The read-only check never renews the authentication inactivity window. Successful authenticated activity on other web routes still renews it. A React-only route change does not send a request to Laravel.

## Manual smoke test

On a development SQLite database, run `php artisan migrate`. Install and build the tracked frontend dependencies with `npm ci` and `npm run build`, then start `php artisan serve`. On Windows PowerShell, use `npm.cmd` if script execution blocks the npm shim. If the sandbox blocks Vite's default config loader, run `npm.cmd run build -- --configLoader native`.

1. Open `/register` in a private window. Submit an empty form and confirm the required-field messages. Create a student with a fictional email and confirm you land on the student dashboard already signed in. Log out and repeat the email on registration to see the duplicate-email error.
2. Register a company with a different email. Select Company representative, verify the company-name field appears, and submit once with it empty before completing the form. Confirm you land on the company dashboard signed in. Check the layout at a narrow viewport.
3. Try a wrong password and an unknown email on `/login`. Both show the same error. Sign in as each role and verify the correct dashboard, user name, and role after a full refresh. Request the other role's dashboard directly and confirm HTTP 403.
4. Click Log out. Reload the protected dashboard and confirm the browser returns to sign-in.
5. Sign in again and leave the session idle for 30 minutes. Do not refresh the dashboard during the wait. The browser returns to sign-in when the server confirms expiry. The Laravel tests exercise the exact threshold with simulated time.
