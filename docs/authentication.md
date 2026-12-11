# Authentication backend

OPPORA uses Laravel's `web` session guard. Requests from React should be same-origin and send `Accept: application/json`. The browser keeps the HTTP-only session cookie. Laravel's `web` middleware checks CSRF on every POST. Send the current URL-decoded `XSRF-TOKEN` cookie in the `X-XSRF-TOKEN` header, or use `@csrf` in a Blade form. Login and logout rotate the CSRF token, so read the current token for each submission.

| Method and path | Route name | Access | Request fields | JSON success |
| --- | --- | --- | --- | --- |
| GET `/login` | `login` | Public | None | Existing React shell |
| POST `/register` | `register.store` | Guest | `full_name`, `email`, `password`, `role`, and `company_name` for companies | 201 with `{"message":"Account created."}` |
| POST `/login` | `login.store` | Guest | `email`, `password` | 200 with `user` containing `id`, `full_name`, and `role`, plus `redirect_to` |
| POST `/logout` | `logout` | Authenticated | None | 204 |
| GET `/student/dashboard` | `student.dashboard` | Student | None | Existing React shell |
| GET `/company/dashboard` | `company.dashboard` | Company | None | Existing React shell |

Registration creates the account and profile in one transaction. A student leaves university and major blank. A company representative sets the company name and leaves the other profile fields blank. The user signs in separately. Email matching follows the existing SQLite column's equality rules. Full and company names and email addresses have a 255-character limit. Password input must be non-empty and supported by the configured hasher. Bcrypt accepts up to 72 bytes, or the configured lower limit, and disallows null bytes.

JSON requests receive 422 and Laravel's field errors for validation failures, 401 for incorrect credentials or guest access to a protected route, 403 for the wrong role, and 419 for a missing or stale CSRF token. An already authenticated user submitting to a guest-only route receives a redirect. Browser form submissions use Laravel's validation redirects and session errors. Successful browser registration and logout go to `/login`, and browser login redirects to the stored role's dashboard.

Apply `['auth:web', 'role:student']` or `['auth:web', 'role:company']` to role-specific Laravel web routes. The web group also expires authenticated sessions after 30 idle minutes, based on the last successful authenticated request. React-only navigation does not contact the server. Future screens should handle 401 by returning to sign-in and establish a fresh CSRF token after 419. The future React integration should replace the mock authentication state, restore it from the Laravel session on page reload, map `full_name` to the display name, and use `redirect_to` after login. Dashboard content and session bootstrap for React remain part of frontend integration.

## Manual smoke test

Use a development SQLite database with the baseline migrations applied. Run `php artisan migrate`, build the existing React assets with `npm ci` and `npm run build`, then start `php artisan serve`. On Windows PowerShell, use `npm.cmd` if script execution blocks the npm shim.

Open `/login` in a private window. In the devtools console, define a helper for same-origin requests. It returns the response without printing passwords, session identifiers, or CSRF tokens.

```js
const authPost = (path, fields = {}) => {
    const cookie = document.cookie.split('; ').find(row => row.startsWith('XSRF-TOKEN='));
    const token = decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));

    return fetch(path, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': token,
        },
        body: JSON.stringify(fields),
    });
};
```

1. Send `POST /register` with fictional credentials and role `student`. Expect 201. In a separate attempt, use role `company`, a different email, and a `company_name`. Expect 201. Repeat an email to check 422.
2. Send `POST /login` with one registered email and a wrong password, then try an unknown email. Expect the same 401 response. Submit the registered email and password. Expect 200 with the corresponding `redirect_to`.
3. Use `fetch('/student/dashboard', { headers: { Accept: 'application/json' } })` to inspect the HTTP status for a student session. Expect 200 on the student's path and 403 on the company's path. Reverse the checks for a company session.
4. Send `POST /logout` and expect 204. The dashboard request should now return 401. Sign in again and leave the server session idle for 30 minutes to verify expiration. The automated test covers the exact threshold without waiting.
