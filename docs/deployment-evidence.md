# Deployment evidence log

Evidence for the Software Development Practices report. Every result below was produced by a command that was run and whose output was read; raw logs are in `storage/logs/` (not committed, they may hold local paths). Nothing here is marked verified on Railway until it has been checked on the live service.

Environment: Windows 11, PHP 8.3.28 (CLI), Composer 2.11.4, Node 24.16.0, npm 11.13.0. Branch `feature/deployment`, based on commit `6ad6018`. Committed locally on 19 December 2026 in `0624563`, `96893f5` and `c3bfc26` (evidence log and health-check timeout); not pushed yet.

## Baseline

| Check | Result | Log |
| --- | --- | --- |
| Laravel tests before this stage | 147 passed, 1,264 assertions | `stage2-tests.log` |
| Composer audit before the update | 27 advisories in 8 packages: guzzlehttp/guzzle, laravel/framework, symfony/error-handler, symfony/http-foundation, symfony/http-kernel, symfony/mailer, symfony/mime, symfony/routing | `stage3-audit-before.json` |

## Issues

### DEP-01 Vulnerable Composer dependencies

- **Severity:** High as a group. The ones that touch OPPORA directly are laravel/framework operator injection in `whereRelation()`/`wherePivot()`/`whereNot()`, and symfony/http-foundation forwarded-header parsing that could let a client choose its IP behind a trusted proxy (affects the per-IP login limit). Several others (HttpCache, PostgreSQL sessions, S/MIME, SMTP) are in code paths OPPORA does not use, but the fixed versions were taken anyway because they are patch or minor releases.
- **Root cause:** locked versions older than the fixed releases.
- **Solution:** targeted `composer update` of the 20 affected packages only, inside Laravel 12: laravel/framework 12.76.0 → 12.77.0, guzzlehttp/guzzle 7.17.4 → 7.19.1, guzzlehttp/psr7 2.13.7 → 2.13.8, symfony/* 7.4.2x → 7.4.26/7.4.27, monolog 3.13.0 → 3.14.0, carbon 3.15.2 → 3.16.0, league/commonmark 2.10.11 → 2.10.15. No major version changed, no advisory was ignored, no platform check was bypassed.
- **Files:** `composer.lock`.
- **Verification:** `composer audit --locked` → "No security vulnerability advisories found" (`stage3-audit-after.json`); `composer validate --strict` → valid; `composer check-platform-reqs --lock` → all success on PHP 8.3.28; full test suite (below).
- **Status:** Resolved locally. **Commit:** `0624563`.

### DEP-02 PHP constraint lower than what the lock file needs

- **Severity:** Medium (deployment blocker risk).
- **Root cause:** `composer.json` allowed PHP `^8.2`, but the locked `laravel/pint` 1.32.3 requires PHP `^8.3.0`. Railpack picks the PHP version from `composer.json`, so a build could get a PHP version that cannot install the locked packages.
- **Solution:** `"php": "^8.3"` in `composer.json` (and the lock's platform entry), README stack table updated to "PHP 8.3+".
- **Files:** `composer.json`, `composer.lock`, `README.md`, `docs/deployment.md`.
- **Verification:** `composer validate --strict` and `composer check-platform-reqs --lock` pass. The PHP version Railpack actually installs for `^8.3` is not documented (Railpack's default is 8.4) and must be read from the next Railway build log.
- **Status:** Resolved locally; Railway build log still to confirm. **Commit:** `0624563`.

### DEP-03 npm dependencies

- **Result:** `npm audit` → found 0 vulnerabilities (`stage3-npm-audit.json`). No change made; `package.json` and `package-lock.json` are untouched.
- **Status:** No issue.

### SEC-01 No minimum password length at registration

- **Severity:** Medium (OWASP A07 Identification and Authentication Failures; ASVS 2.1.1 and NIST SP 800-63B ask for at least 8 characters).
- **Root cause:** the registration rules checked only that the password was a string the bcrypt hasher could process, so a one-character password was accepted.
- **Solution:** `min:8` on the registration password. Sign-in is unchanged, so any existing account keeps working. The form already shows the server's field error, so the UI did not change.
- **Files:** `app/Http/Controllers/AuthenticationController.php`, `tests/Feature/SecurityHardeningTest.php`.
- **Verification:** new tests: 7 characters rejected with 422 and no user created, exactly 8 accepted, an existing short-password account can still sign in.
- **Status:** Resolved locally. **Commit:** `96893f5`.

### SEC-02 No browser hardening headers

- **Severity:** Low to Medium (OWASP A05 Security Misconfiguration). Without them any site could frame OPPORA pages (clickjacking on the status-change and close buttons), and full page URLs leaked in the Referer header.
- **Root cause:** Laravel sends none of these headers by default and the app added none.
- **Solution:** `AddSecurityHeaders` global middleware: `X-Frame-Options: DENY`, `Content-Security-Policy: frame-ancestors 'none'`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, and `Strict-Transport-Security: max-age=31536000` on HTTPS requests only. A header a route already set is kept. The CV is opened in its own tab, not in a frame, so it is unaffected. No full script CSP was added: it would need nonces for Vite and is a larger change than this finding justifies.
- **Files:** `app/Http/Middleware/AddSecurityHeaders.php`, `bootstrap/app.php`, `tests/Feature/SecurityHardeningTest.php`.
- **Verification:** new tests check the headers on a page, a JSON API response and `/health`, and that HSTS is sent only over HTTPS.
- **Status:** Resolved locally; to be checked on the live domain. **Commit:** `96893f5`.

### DEP-04 Railway build of `6ad6018` failed

- **Observed (Railway dashboard, deployment of `6ad6018`):** "Build › Build image" failed after 30 s. The step shown is `npm install`: `npm warn config production Use --omit=dev instead`, then `exit code: 137: context canceled`.
- **Analysis:** Railpack's source (`core/providers/php/php.go`, `node/node.go`, read 19 December 2026) runs `composer install --optimize-autoloader --no-scripts --no-interaction` (development packages included) and `npm install` as separate build steps that join at the asset build. "context canceled" means BuildKit stopped the npm step, which happens when a sibling step fails; it does not by itself show a memory problem. Railpack turns `"php": "^8.2"` into a PHP 8.2 image, and the locked `laravel/pint` 1.32.3 requires PHP `^8.3.0`, so `composer install` on that commit cannot succeed. The npm warning comes from Railpack setting `NPM_CONFIG_PRODUCTION=false`; it is a deprecation notice, and development packages (Vite, Tailwind) are still installed.
- **Status:** Resolved. After pushing `0624563`..`c3bfc26` on 19 December 2026 the Railway build of `c3bfc26` succeeded and the deployment is ACTIVE, with the dashboard showing php@8.3.38 and node@26.14.0. The full log of the failed build was never read, so the composer error itself was not seen; the PHP constraint is the most likely fix, since the rest of that push was patch-level dependency updates, application code and docs, none of which touch the build.

### OPS-01 Health-check timeout recorded inconsistently

- `railway.json` said 180 s while the guide and the dashboard setting say 300 s. `railway.json` now says 300 s. Railway does not read the file for this service, so this only keeps the record accurate.

## Security review: areas checked with no change needed

| Area | What was checked | Verdict |
| --- | --- | --- |
| Password storage | bcrypt via `Hash::make` plus the `hashed` cast; 72-byte and null-byte guard | OK |
| Login brute force | `throttle:login` per email+IP (5/min) and per IP (60/min); registration 30/h per IP | OK |
| Client IP behind proxy | `UseProxyClientIpHeader` uses `X-Real-IP` only from `TRUSTED_PROXIES`; `*` refused | OK (Railway single-service assumption documented) |
| Role authorization | `role:` middleware on every student and company route group | OK |
| IDOR | company opportunity, application list, application detail, status change and CV download all compare `company_id` with the signed-in company; students only reach their own records through relations | OK |
| Status transitions | pending → under_review → accepted/rejected only, compare-and-set update, history row per change, inside a transaction | OK |
| Duplicate applications | unique student/opportunity pair, `firstOrCreate` inside a transaction | OK |
| Mass assignment | every write uses validated fields or explicit arrays; `missing` rules reject ownership and status fields | OK |
| SQL injection | Eloquent bindings; LIKE search escaped; raw `orderByRaw` has no user input | OK |
| XSS | React escapes output; no `dangerouslySetInnerHTML`; company website limited to http/https URLs | OK |
| CSRF | Laravel `ValidateCsrfToken` on all web routes; Axios sends `X-XSRF-TOKEN` | OK |
| Sessions | regenerated on login, invalidated on logout, 30-minute idle expiry on the server; passive session check does not renew | OK |
| Cross-tab state | session re-checked on page visibility, UI cleared on 401 (existing tests) | OK |
| CV files | PDF by extension and content, 5 MB, random name on the private disk, streamed with `nosniff` and `no-store` after ownership checks | OK |
| Secrets | `.env`, SQLite files, CVs and backups are git-ignored; production values only in Railway variables | OK |
| Error handling | `APP_DEBUG=false`, `LOG_LEVEL=warning` in production variables | OK, to confirm live |

Theoretical or not applicable: Symfony HttpCache, PdoSessionHandler on PostgreSQL, S/MIME and SMTP advisories (features OPPORA does not use, fixed anyway by DEP-01); Laravel's default `/up` route (returns no data).

## Regression checks after the fixes

| Check | Result | Log |
| --- | --- | --- |
| `php artisan test` | 152 passed, 1,306 assertions (147 previous tests unchanged plus 5 new) | `stage4-tests.log` |
| Pint on changed PHP files | passed | — |
| `composer validate --strict` | valid | — |
| `composer audit --locked` | no advisories | `stage3-audit-after.json` |
| `npm audit` | 0 vulnerabilities | `stage3-npm-audit.json` |
| `npm run build` | built, 137 modules | `stage4-build.log` |
| `git diff --check` | clean | — |

## Railway

Deployed `c3bfc26` from `feature/deployment` on 19 December 2026 (pushed once with the team's approval). Railway dashboard: deployment ACTIVE, "Deployment successful", php@8.3.38, node@26.14.0, EU West, 1 replica, volume `oppora-volume` attached. Signing in to Railway with GitHub had first failed with `pkce_cookie_missing` (browser cookie issue).

### Live checks run from the development machine (curl, no sign-in, 19 December 2026 22:45 UTC)

| Check | Result |
| --- | --- |
| `GET /health` | 200, `{"status":"ok","checks":{"database":true,"storage":true}}`, `Cache-Control: no-store` |
| HTTP to HTTPS | `http://.../login` → 301 to `https://.../login` |
| Security headers (SEC-02) | on `/health` and `/login`: `X-Frame-Options: DENY`, `frame-ancestors 'none'`, `nosniff`, `strict-origin-when-cross-origin`, `Strict-Transport-Security: max-age=31536000` |
| Session cookie | `oppora_session`: `secure; httponly; samesite=lax`, Max-Age 1800 (30 min); `XSRF-TOKEN`: `secure; samesite=lax` |
| Trusted proxy | asset links are `https://oppora-production.up.railway.app/build/assets/...`, so the forwarded HTTPS scheme is trusted |
| Debug off | unknown API route → 404 `{"message": ...}` with no exception class, file or trace; POST `/login` without token → 419 "CSRF token mismatch." |
| Unauthenticated API | `GET /api/student/profile` → 401 |
| Private files | `/.env`, `/database/database.sqlite`, `/storage/logs/laravel.log`, `/composer.json` return the React page shell, not the files |

Note: responses carry `X-Powered-By: PHP/8.3.38` (version disclosure, low; `expose_php` is set by the FrankenPHP image).

### Still to verify on the live service

These need signed-in fictional accounts and are done by a team member in the browser: registration and login for both roles, logout and idle expiry, profiles, CV upload and authorized download, opportunity create/edit/search/filter/close, application submit and duplicate prevention, valid and invalid status transitions, student tracking, cross-account and cross-role 403s, cross-tab sign-out, the per-IP login limit with two visitors, CV and database persistence after a redeploy, and a backup set on the volume. None of these is claimed yet.

## Stage 6: sign-in after registration, long text, character limits (28 December 2026)

Baseline before this stage: working tree clean and in step with `origin/feature/deployment` at `67159f0`; `php artisan test` 168 passed, 1,399 assertions (`stage6-baseline-tests.log`); `npm audit` 0 vulnerabilities; `composer audit` 16 advisories (`stage6-audit-before.txt`).

### DEP-05 New Composer advisories

- **Severity:** as published for league/commonmark, nesbot/carbon and phpseclib/phpseclib (16 advisories in 3 packages, published after stage 3).
- **Solution:** targeted `composer update league/commonmark nesbot/carbon phpseclib/phpseclib --with-dependencies`: commonmark 2.10.15 → 2.11.5, carbon 3.16.0 → 3.17.0, nette/utils 4.1.6 → 4.1.7, phpseclib 4.0.4 → 4.0.5. No major version changed and no advisory was ignored (`stage6-composer-update.log`, `stage6-audit-after.txt`).

### FEAT-01 Sign in automatically after registration

- **Change:** `POST /register` (and the Google sign-up) creates the account and role profile in one transaction, then signs the user in with the existing `web` session guard, regenerates the session ID and returns the role's dashboard. CSRF, validation, the duplicate-email check, reCAPTCHA, role checks, the registration rate limit, cross-tab sync and the 30-minute idle timeout are unchanged.
- **Tests:** `RegistrationSignInTest` (9 new tests): each role is signed in and sent to its own dashboard and cannot use the other role's API; the session ID changes; invalid input, a duplicate email and a failed profile insert sign nobody in and leave no partial account; a signed-in user cannot register again; a missing CSRF token gets 419; the browser form gets a 303 to the dashboard. Three existing tests asserted the old behaviour (guest after registration); they now assert the requested behaviour, and the duplicate-email and rate-limit tests sign out between registrations.
- **Browser check (local):** a new company and a new student each landed on their dashboard, signed in.

### UI-01 Long text overflowed cards, tables and the navigation bar

- **Root cause:** no wrapping rule for unbroken strings, flex children without `min-w-0`, a fixed table inside a card that hides overflow, and no direction handling for Arabic.
- **Solution and check:** see `docs/long-text.md`. Every student and company page was checked locally at 375, 768, 1024 and 1440 px with long, unbroken and Arabic text: no element extends past the viewport, and the full text is reachable on the details pages, in forms and in tooltips.
- **Not checked yet:** the real Artizen records exist only in production; they are to be viewed live after deployment. Their content is not changed by this stage.

### SEC-03 Character limits differed from what the fields need

- **Change:** field-specific limits shared by server validation and the forms, with counters on long fields (`docs/long-text.md` gives each limit and its reason). Records saved before the limits stay readable and can still be saved unchanged; only the owner's own stored text widens a limit (found in review: otherwise a company could learn the length of another company's text from the validation result).
- **Tests:** `TextLimitsTest` (10 tests): browser and server limits match; exactly the limit passes and one more fails; Arabic counts characters, not bytes; old long company, opportunity and student records can still be saved but not lengthened; another company's text does not widen a limit; long existing skills stay, new ones must fit; the search text is limited.

### Regression checks after stage 6

| Check | Result | Log |
| --- | --- | --- |
| `php artisan test` | 187 passed, 1,542 assertions (168 previous tests, 3 updated as described in FEAT-01, plus 19 new) | `stage6-tests.log` |
| Pint on changed PHP files | passed (5 files untouched by this stage still fail Pint's import rules: 3 API resources, `bootstrap/providers.php`, `config/auth.php`) | — |
| `composer validate --strict` | valid | — |
| `composer audit --locked` | no advisories | `stage6-audit-after.txt` |
| `npm audit` | 0 vulnerabilities | `stage6-npm-audit.txt` |
| `npm run build` | built, 141 modules | `stage6-build.log` |
| `git diff --check` | clean | — |

Not yet deployed or checked on Railway.

## Rollback

- Dependencies: restore `composer.json` and `composer.lock` from commit `6ad6018` and run `composer install`.
- Code: each fix is self-contained (one rule, one middleware line), so reverting its commit removes it.
- Railway: redeploy the previous successful deployment from the dashboard; the volume keeps the data.
