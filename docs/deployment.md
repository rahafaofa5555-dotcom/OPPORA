# Deployment, backups and recovery

OPPORA runs unchanged in production: one Laravel application serving the React build, a SQLite database and private CV files on a persistent volume. The production host is **Railway** on its Free plan, which needs no payment card. alwaysdata was the first choice, but its sign-up now requires credit-card validation, so it was dropped on 17 December 2026.

## Hosting facts this setup relies on

| Fact | Source |
| --- | --- |
| Free plan: $0, no credit card; 30-day trial with a one-time $5 credit first | [Railway pricing](https://railway.com/pricing), [Free plan](https://docs.railway.com/pricing/free-plan) |
| Free limits: up to 1 vCPU and 0.5 GB RAM per service, 1 volume of 0.5 GB, `*.up.railway.app` domain | [Free plan](https://docs.railway.com/pricing/free-plan), [Volumes](https://docs.railway.com/volumes/reference) |
| Free services sleep after 5–10 minutes without outbound traffic and wake on the next request; a sleeping service is not charged | [Free plan](https://docs.railway.com/pricing/free-plan) |
| When the monthly credit runs out, services stop until the next cycle; volumes are kept. The docs give the Free credit as both $1 and $5 a month, so watch usage | [Free plan](https://docs.railway.com/pricing/free-plan), [Plans](https://docs.railway.com/reference/pricing) |
| All public traffic is HTTPS (TLS 1.2+); plain HTTP GET is redirected | [Specs & limits](https://docs.railway.com/networking/public-networking/specs-and-limits) |
| Volumes are mounted at runtime only, not at build or pre-deploy time | [Volumes guide](https://docs.railway.com/guides/volumes), [Pre-deploy](https://docs.railway.com/guides/pre-deploy-command) |
| Railpack detects Laravel, serves it with FrankenPHP (document root `public/`), builds the npm assets, and runs migrations, `storage:link` and `optimize` at start | [Railpack PHP](https://railpack.com/languages/php), [Railway Laravel guide](https://docs.railway.com/guides/laravel) |

## How OPPORA runs on Railway

- The service settings live in the Railway dashboard: builder Railpack, start command `sh scripts/railway-start.sh`, health check `/health` (300 s), restart on failure. `railway.json` records the same values but is not read: Railway deprecated config files, and services created after 2026-08-28 cannot opt in to them.
- Railpack takes the PHP version from `composer.json` (`"php": "^8.3"`); there is no variable to override it. PHP 8.3 matches development, and Pint, a development dependency, needs it.
- `scripts/railway-start.sh` creates `/data/private` and `/data/backups` and the SQLite file on the volume. It runs a backup if the newest one is 20 hours old or more, starts the Laravel scheduler (which checks hourly), then hands over to Railpack's Laravel start-up.
- One volume mounted at `/data` holds everything that must persist: `database.sqlite` (with sessions and cache), `private/` (CVs) and `backups/`.

## Production variables (Railway service → Variables; never in Git)

| Variable | Value |
| --- | --- |
| `APP_NAME` | `OPPORA` |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_KEY` | a new key: `php artisan key:generate --show` on a development machine |
| `APP_URL` | `https://<service>.up.railway.app` |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stderr` / `warning` |
| `DB_CONNECTION` / `DB_DATABASE` / `DB_FOREIGN_KEYS` / `DB_BUSY_TIMEOUT` | `sqlite` / `/data/database.sqlite` / `true` / `5000` |
| `SESSION_DRIVER` / `SESSION_LIFETIME` / `SESSION_SECURE_COOKIE` | `database` / `30` / `true` |
| `CACHE_STORE` / `QUEUE_CONNECTION` | `database` / `database` |
| `FILESYSTEM_DISK` / `PRIVATE_STORAGE_ROOT` | `local` / `/data/private` |
| `OPPORA_BACKUP_PATH` / `OPPORA_BACKUP_KEEP` / `OPPORA_BACKUP_MIN_KEEP` / `OPPORA_BACKUP_MAX_MB` | `/data/backups` / `7` / `3` / `150` |
| `TRUSTED_PROXIES` / `TRUSTED_PROXY_CLIENT_IP_HEADER` | `100.0.0.0/8` / `X-Real-IP` (reasons below; never `*`) |
| `LOGIN_ATTEMPTS_PER_MINUTE` / `LOGIN_IP_ATTEMPTS_PER_MINUTE` / `REGISTRATIONS_PER_HOUR` | `5` / `60` / `30` |

### Login extras: "I'm not a robot" and "Continue with Google"

Both are off until their keys are set, so development and tests need no Google account.

| Variable | Where it comes from |
| --- | --- |
| `RECAPTCHA_SITE_KEY` / `RECAPTCHA_SECRET_KEY` | [reCAPTCHA admin](https://www.google.com/recaptcha/admin/create): type **reCAPTCHA v2 → "I'm not a robot" Checkbox**, domains `oppora-production.up.railway.app` (and `localhost` for a development key) |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` | Google Cloud Console → APIs & Services → OAuth consent screen (External, scopes `openid email profile`), then Credentials → OAuth client ID → Web application, authorized redirect URI `https://oppora-production.up.railway.app/auth/google/callback` |
| `GOOGLE_REDIRECT_URI` | `/auth/google/callback` (made absolute from `APP_URL`) |

- The secret keys never reach the browser; the page receives only the reCAPTCHA site key.
- The server checks every reCAPTCHA token with Google and rejects the form if Google cannot be reached. In production it also checks that the token was solved on the `APP_URL` host.
- Google sign-in accepts only verified Google emails. An existing account with that email signs in. A new visitor picks student or company on the registration page; that account has no usable password and signs in with Google only.
- Using these sends the visitor's IP and browser data to Google, so the privacy notice should say so.

Production starts with an empty database and is never seeded. `DatabaseSeeder` refuses to run when `APP_ENV=production`.

### Trusted proxy

Railway's edge terminates HTTPS and forwards plain HTTP to the container. Laravel must trust the edge to see HTTPS (Secure cookies, `https://` asset links) and the visitor's IP (per-visitor rate limits).

Facts and decisions:

- Railway documents `X-Forwarded-Proto` (always `https`) and `X-Real-IP` (the client's IP) on forwarded requests. It does not document `X-Forwarded-For` ([Specs & limits](https://docs.railway.com/networking/public-networking/specs-and-limits)). So OPPORA takes the client IP from `X-Real-IP` (`TRUSTED_PROXY_CLIENT_IP_HEADER=X-Real-IP`, handled by `UseProxyClientIpHeader`), and only when the request comes straight from a trusted proxy.
- Railway publishes no stable address range for its proxies. Its staff state that the edge overwrites the forwarding headers a visitor sends, and that with one service and no TCP proxy the edge is the only way in. Railway's Caddy guide trusted `100.0.0.0/8` for its proxy. Its current version trusts every address, which OPPORA refuses. We use `TRUSTED_PROXIES=100.0.0.0/8`.
- This is safe only while the production environment has a single service and no TCP proxy. Adding another service or a TCP proxy to the environment would let something other than the edge send forwarding headers, so revisit this setting first.
- Host, port and prefix headers are never trusted.
- If Railway ever moves its proxies outside `100.0.0.0/8`, pages fail visibly: assets load as `http://` and browsers block them. Rate limits would then count everyone as one visitor. The live checks below catch this after every deploy.

Live checks after each deploy: pages load their assets over `https://`, the session cookie is Secure, and the per-IP login limit counts two different visitors separately.

### Disk budget (0.5 GB volume)

The database is a few MB. CVs are at most 5 MB each, and sample CVs are usually far smaller. The first backup set copies every CV once; later sets hard-link unchanged CVs, so they add almost nothing. `OPPORA_BACKUP_MAX_MB=150` drops retention to 3 sets if backups grow past 150 MB. The volume does not protect against losing the volume itself, so download a recent set to a team laptop weekly. Never commit backups to Git: they contain personal data.

## Deploying

1. The repository owner installs the Railway GitHub App on their account with access to `OPPORA` only. Railway cannot list a collaborator's repositories otherwise, and without it there are no branch lists or automatic deploys.
2. Railway: New Project → Empty project → GitHub Repository → `OPPORA`, branch `feature/deployment` (later `main`). Changes are staged until **Deploy** is pressed.
3. Settings: start command `sh scripts/railway-start.sh`, health check path `/health`, region EU West (Amsterdam), serverless off during the trial.
4. Attach a volume mounted at `/data`, set the variables above (`APP_URL=https://${{RAILWAY_PUBLIC_DOMAIN}}`), and generate the domain.
5. `APP_KEY` is generated in the browser and never pasted into chats, documents or Git. Note that the staged-changes panel shows variable values in plain text, so close it before sharing your screen.
6. Deploy. Railway builds with Railpack, starts with `scripts/railway-start.sh`, and waits for `/health` to return 200. Every later push to the branch deploys again automatically; the volume keeps the data.

## Staging (isolated from production)

Staging is a separate Railway environment or service with its own volume, so it has its own SQLite file (sessions and cache included) and its own private storage. It also gets its own variables, with a different `APP_KEY`, `APP_URL` and `SESSION_COOKIE`, and its own `*.up.railway.app` domain. It shares no file, key or cookie with production. Check isolation by confirming that signing in to one does not sign in to the other, and that a CV uploaded on staging does not appear in production storage.

## Backups (NFR-05)

`php artisan oppora:backup` makes one set in `storage/app/backups/<date_time>/`:

- `database.sqlite`, a consistent snapshot made with SQLite `VACUUM INTO`;
- `files/cvs/...`, every CV the snapshot refers to;
- `manifest.json`, with row counts and SHA-256 checksums.

The site is in maintenance mode for the few seconds the copy takes, so no upload can fall between the database and file copies. A set is only kept after every check passes. A missing CV file fails the backup and leaves a `.partial` folder for inspection. Unchanged CVs are hard-linked to the previous set, so they take no extra space. Seven sets are kept; if the backup folder grows past `OPPORA_BACKUP_MAX_MB`, only three are kept and a warning is logged.

On Railway the scheduler runs `oppora:backup --max-age=20` every hour, and the start script runs it at every start (it skips a fresh database with no tables). While the service is awake, a set is made at least every 21 hours.

**NFR-05 compliance is partial on the Free plan.** Free services sleep after 5–10 idle minutes, and Free has no cron jobs. If the service goes to sleep soon after data changes, the next backup only happens at the next wake, which can be more than a day later. Those changes are safe on the persistent volume in the meantime, but they are not yet in a backup set. During the 30-day trial, services do not sleep, so the hourly check gives true daily backups. Report this honestly: daily backups are guaranteed only while the service stays awake. The NFR-05 restore target (within one hour) is verified separately by the drill. Backup sets live on the same volume, so the weekly download to a team laptop is the only copy that survives losing the volume.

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

Load-testing the hosted Free service would use up its small monthly credit, and Railway does not explicitly allow it. So the full test runs locally against a production-mode copy, and only a light check runs on Railway. Both results are reported, including a failure to meet the target.

1. Use a separate local database: set `DB_DATABASE` to a new file such as `database/performance.sqlite` in a separate `.env`, then migrate.
2. `php artisan oppora:seed-performance --opportunities=1000 --students=50` (note the printed password)
3. Serve the app in production mode, then run `k6 run -e BASE_URL=... -e STUDENT_PASSWORD=... tests/performance/search.js`. Use `LOGIN_IP_ATTEMPTS_PER_MINUTE=100` so that 50 virtual users can sign in from one address.
4. Pass: 95% of search requests under 2 seconds, with under 1% errors. Record the median, p95, maximum and error rate.

## Availability (NFR-04)

Point a free external monitor at `https://<service>.up.railway.app/health`. Frequent checks keep a Free service awake and use credit, so choose the interval after checking usage in the Railway dashboard. It returns 200 when the database answers and private storage is writable, and 503 otherwise, including during maintenance. Report measured availability (successful checks ÷ all checks) for the exact period, with every outage.

## Rollback

- **Code:** redeploy the previous deployment from the Railway dashboard, or push a revert.
- **Data:** `php artisan oppora:restore <set>` (Railway shell). The start script backs up before migrations when the newest set is 20+ hours old; take a manual `oppora:backup` before risky deploys.
- **Provider:** the app is a standard Laravel + SQLite app, so it moves to any PHP host with a persistent disk. `scripts/deploy.sh` is the update routine for an SSH-based host of that kind.
