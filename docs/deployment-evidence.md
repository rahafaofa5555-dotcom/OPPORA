# Deployment evidence log

Evidence for the Software Development Practices report. Every result below was produced by a command that was run and whose output was read; raw logs are in `storage/logs/` (not committed, they may hold local paths). Nothing here is marked verified on Railway until it has been checked on the live service.

Environment: Windows 11, PHP 8.3.28 (CLI), Composer 2.11.4, Node 24.16.0, npm 11.13.0. Branch `feature/deployment`, based on commit `6ad6018`. All changes below are uncommitted in the working tree until the team approves commits.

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
- **Status:** Resolved locally. **Commit:** not yet committed.

### DEP-02 PHP constraint lower than what the lock file needs

- **Severity:** Medium (deployment blocker risk).
- **Root cause:** `composer.json` allowed PHP `^8.2`, but the locked `laravel/pint` 1.32.3 requires PHP `^8.3.0`. Railpack picks the PHP version from `composer.json`, so a build could get a PHP version that cannot install the locked packages.
- **Solution:** `"php": "^8.3"` in `composer.json` (and the lock's platform entry), README stack table updated to "PHP 8.3+".
- **Files:** `composer.json`, `composer.lock`, `README.md`, `docs/deployment.md`.
- **Verification:** `composer validate --strict` and `composer check-platform-reqs --lock` pass. The PHP version Railpack actually installs for `^8.3` is not documented (Railpack's default is 8.4) and must be read from the next Railway build log.
- **Status:** Resolved locally; Railway build log still to confirm. **Commit:** not yet committed.

### DEP-03 npm dependencies

- **Result:** `npm audit` → found 0 vulnerabilities (`stage3-npm-audit.json`). No change made; `package.json` and `package-lock.json` are untouched.
- **Status:** No issue.

### SEC-01 No minimum password length at registration

- **Severity:** Medium (OWASP A07 Identification and Authentication Failures; ASVS 2.1.1 and NIST SP 800-63B ask for at least 8 characters).
- **Root cause:** the registration rules checked only that the password was a string the bcrypt hasher could process, so a one-character password was accepted.
- **Solution:** `min:8` on the registration password. Sign-in is unchanged, so any existing account keeps working. The form already shows the server's field error, so the UI did not change.
- **Files:** `app/Http/Controllers/AuthenticationController.php`, `tests/Feature/SecurityHardeningTest.php`.
- **Verification:** new tests: 7 characters rejected with 422 and no user created, exactly 8 accepted, an existing short-password account can still sign in.
- **Status:** Resolved locally. **Commit:** not yet committed.

### SEC-02 No browser hardening headers

- **Severity:** Low to Medium (OWASP A05 Security Misconfiguration). Without them any site could frame OPPORA pages (clickjacking on the status-change and close buttons), and full page URLs leaked in the Referer header.
- **Root cause:** Laravel sends none of these headers by default and the app added none.
- **Solution:** `AddSecurityHeaders` global middleware: `X-Frame-Options: DENY`, `Content-Security-Policy: frame-ancestors 'none'`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, and `Strict-Transport-Security: max-age=31536000` on HTTPS requests only. A header a route already set is kept. The CV is opened in its own tab, not in a frame, so it is unaffected. No full script CSP was added: it would need nonces for Vite and is a larger change than this finding justifies.
- **Files:** `app/Http/Middleware/AddSecurityHeaders.php`, `bootstrap/app.php`, `tests/Feature/SecurityHardeningTest.php`.
- **Verification:** new tests check the headers on a page, a JSON API response and `/health`, and that HSTS is sent only over HTTPS.
- **Status:** Resolved locally; to be checked on the live domain. **Commit:** not yet committed.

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

Not yet done in this stage. Railway deploys from the GitHub branch, so the fixes reach Railway only after they are committed and pushed, which waits for the team's approval. The previous build and runtime logs must be read from the Railway dashboard; the Railway CLI is not installed on this machine.

Still to verify on the live service (none of it is claimed yet): PHP version in the build log, asset build, migrations on the volume, `/health` 200, Secure session cookie, security headers, both roles' workflows with fictional accounts, CV persistence after a redeploy, backup set creation, and the per-IP login limit.

## Rollback

- Dependencies: restore `composer.json` and `composer.lock` from commit `6ad6018` and run `composer install`.
- Code: each fix is self-contained (one rule, one middleware line), so reverting its commit removes it.
- Railway: redeploy the previous successful deployment from the dashboard; the volume keeps the data.
