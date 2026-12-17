# Deployment, backups and recovery

OPPORA runs unchanged in production: one Laravel application serving the React build, a SQLite database file and private CV files on a persistent disk. The production host is the **alwaysdata Free** plan (no cost, no payment card, no time limit); **Railway Free** is the fallback.

## Hosting facts this setup relies on

| Fact | Source |
| --- | --- |
| Commercial use is prohibited on Free; non-commercial coursework is not | [Public Cloud restrictions](https://help.alwaysdata.com/en/accounts/public-cloud-restrictions) |
| One free account per person | [Profile suspension](https://help.alwaysdata.com/en/accounts/suspension) |
| An account can host as many sites as needed; a site address can include a path | [Sites](https://help.alwaysdata.com/en/web-hosting/sites/) |
| The front proxy terminates HTTPS, connects to PHP over HTTP, sends `X-Forwarded-Proto`, `X-Forwarded-For`, `X-Real-IP` and strips client-sent copies | [HTTP stack](https://help.alwaysdata.com/en/docs/web-hosting/sites/http-stack/) |
| Daily backups in `~/admin/backup`, kept 3 days on Free, stored off-site, not counted in the disk quota | [Backups](https://help.alwaysdata.com/en/docs/web-hosting/backups/), [disk quota](https://help.alwaysdata.com/en/remote-access/misc) |
| Scheduled tasks under Advanced → Scheduled tasks | [Scheduled tasks](https://help.alwaysdata.com/en/tasks) |
| The profile may be suspended after an unstated number of idle days: log in to the admin panel regularly | [Public Cloud restrictions](https://help.alwaysdata.com/en/accounts/public-cloud-restrictions) |

Still to confirm during account setup: sign-up from Libya, and scheduled tasks on the Free plan.

## Production environment (`.env` on the server only, `chmod 600`)

| Variable | Value |
| --- | --- |
| `APP_NAME` | `OPPORA` |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_KEY` | generated on the server: `php artisan key:generate` |
| `APP_URL` | `https://<account>.alwaysdata.net` |
| `LOG_LEVEL` | `warning` |
| `DB_CONNECTION` / `DB_FOREIGN_KEYS` / `DB_BUSY_TIMEOUT` | `sqlite` / `true` / `5000` |
| `SESSION_DRIVER` / `SESSION_LIFETIME` / `SESSION_SECURE_COOKIE` | `database` / `30` / `true` |
| `FILESYSTEM_DISK` | `local` |
| `TRUSTED_PROXIES` | the proxy address measured on the server (below); never `*` |
| `LOGIN_ATTEMPTS_PER_MINUTE` / `LOGIN_IP_ATTEMPTS_PER_MINUTE` / `REGISTRATIONS_PER_HOUR` | `5` / `60` / `30` |
| `OPPORA_BACKUP_KEEP` / `OPPORA_BACKUP_MIN_KEEP` / `OPPORA_BACKUP_MAX_MB` | `7` / `3` / `300` |

Production starts with an empty database and is never seeded. `DatabaseSeeder` refuses to run when `APP_ENV=production`.

### Trusted proxy

The proxy handles HTTPS, so Laravel must trust it to see HTTPS and the real client IP. That matters for secure cookies, `https://` links, and per-IP rate limits: without it, every visitor would share the proxy's address and one person could lock everyone out. Only the addresses in `TRUSTED_PROXIES` are trusted, and only for `X-Forwarded-For` and `X-Forwarded-Proto`. Host, port and prefix headers are never trusted, and a `*` wildcard is ignored. Measure the address once on the server, set it, then confirm that `https://` links and a Secure session cookie appear.

## First deployment

1. Over SSH: `git clone https://github.com/rahafaofa5555-dotcom/OPPORA.git ~/oppora`, then check out the release tag.
2. `composer install --no-dev --optimize-autoloader`
3. On a development machine: `npm ci && npm run build`, then upload `public/build/` to `~/oppora/public/build/` and to `~/oppora-build/` (used by later updates).
4. Create `.env` as above; `php artisan key:generate`.
5. `touch database/database.sqlite && php artisan migrate --force`
6. `php artisan optimize`
7. Admin panel → Web → Sites: PHP site, root `~/oppora/public`, HTTP-to-HTTPS redirect on.

## Updates

Upload the new `public/build` to `~/oppora-build`, then run `bash scripts/deploy.sh <tag-or-origin/branch>`. The script puts the site in maintenance mode, takes a verified backup, checks out the code, installs dependencies, swaps in the build, migrates, rebuilds caches and brings the site back. If any step fails, the site stays in maintenance mode, so nothing half-updated is served.

## Staging (isolated from production)

Staging has its own folder (`~/oppora-staging`), its own `.env` with a different `APP_KEY`, `APP_URL` and `SESSION_COOKIE`, its own SQLite file (sessions and cache included), its own private storage and its own site address or path. It shares no file, key or cookie with production. Check isolation by confirming that signing in to one does not sign in to the other, and that a CV uploaded on staging does not appear in production storage.

## Backups (NFR-05)

`php artisan oppora:backup` makes one set in `storage/app/backups/<date_time>/`:

- `database.sqlite`, a consistent snapshot made with SQLite `VACUUM INTO`;
- `files/cvs/...`, every CV the snapshot refers to;
- `manifest.json`, with row counts and SHA-256 checksums.

The site is in maintenance mode for the few seconds the copy takes, so no upload can fall between the database and file copies. A set is only kept after every check passes. A missing CV file fails the backup and leaves a `.partial` folder for inspection. Unchanged CVs are hard-linked to the previous set, so they take no extra space. Seven sets are kept; if the backup folder grows past `OPPORA_BACKUP_MAX_MB`, only three are kept and a warning is logged.

Schedule it daily under Advanced → Scheduled tasks, at a quiet hour, using the project's PHP: `php ~/oppora/artisan oppora:backup`. Then confirm from `storage/logs/laravel.log` that it ran on two nights in a row. alwaysdata's own daily backups are a second, off-site layer. Download a recent set weekly to a team laptop; never commit backups to Git, because they contain personal data.

## Restore and the restore drill

`php artisan oppora:restore <set|latest>`:

1. Verifies the set's checksums and row counts. A tampered or incomplete set is refused before anything changes.
2. Asks for confirmation (`--force` skips it) and puts the site in maintenance mode.
3. Takes a safety copy of the current database (`storage/app/backups/pre-restore/`; the newest 3 are kept).
4. Swaps the snapshot in with one atomic rename. It restores missing or changed CV files and checks every row count.
5. If anything fails after the swap, it rolls back: the database from the safety copy, removal of CV files the restore added, and the previous content of any CV it overwrote. The command then reports the failure.

Everyone is signed out after a restore, because sessions live in the database.

**Drill (on staging, timed):** take a backup, change data, run `oppora:restore latest --force`, then check row counts and one CV download. Record the start and end times as NFR-05 evidence; the target is under one hour.

## Performance test (NFR-03)

alwaysdata's documentation neither allows load testing nor allows resource-heavy processes on Free. So the full test runs locally against a production-mode copy, and only a light check runs on the host. Both results are reported, including a failure to meet the target.

1. Use a separate local database: set `DB_DATABASE` to a new file such as `database/performance.sqlite` in a separate `.env`, then migrate.
2. `php artisan oppora:seed-performance --opportunities=1000 --students=50` (note the printed password)
3. Serve the app in production mode, then run `k6 run -e BASE_URL=... -e STUDENT_PASSWORD=... tests/performance/search.js`. Use `LOGIN_IP_ATTEMPTS_PER_MINUTE=100` so that 50 virtual users can sign in from one address.
4. Pass: 95% of search requests under 2 seconds, with under 1% errors. Record the median, p95, maximum and error rate.

## Availability (NFR-04)

Point a free external monitor at `https://<account>.alwaysdata.net/health` every 5 minutes. It returns 200 when the database answers and private storage is writable, and 503 otherwise, including during maintenance. Report measured availability (successful checks ÷ all checks) for the exact period, with every outage.

## Rollback

- **Code:** `bash scripts/deploy.sh <previous tag>`.
- **Data:** `php artisan oppora:restore <set>`. `deploy.sh` takes a backup before every migration.
- **Provider:** move to Railway Free (Docker container plus a 0.5 GB volume for the SQLite file and CVs).
