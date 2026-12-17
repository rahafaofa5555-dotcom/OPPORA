# OPPORA — Student Internship & Job Portal

OPPORA connects university students looking for internships and entry-level jobs with companies that offer them. Students build a profile, upload a PDF CV, search open opportunities and apply. Company representatives publish opportunities, review applicants and their CVs, and move each application from Pending to Under Review to Accepted or Rejected.

University software engineering project by Sabreen and Rahaf.

## Stack

| Layer | Technology |
| --- | --- |
| Backend | Laravel 12 (PHP 8.2+), Eloquent, session authentication, role middleware |
| Frontend | React 19, React Router 7, Vite 6, Tailwind CSS 4, served by the same Laravel app |
| Database | SQLite (required by the project specification) |
| Files | Private Laravel disk `storage/app/private/cvs`, streamed only after authorization checks |

## Local development

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
touch database/database.sqlite      # Windows: type nul > database\database.sqlite
php artisan migrate
php artisan db:seed                 # optional demonstration data (refuses in production)
npm run build                       # or: npm run dev
php artisan serve
```

On Windows PowerShell, use `npm.cmd` if script execution blocks `npm`.

## Tests

```bash
php artisan test          # feature and unit tests, in-memory SQLite
vendor/bin/pint --test    # code style
```

## Operations commands

| Command | Purpose |
| --- | --- |
| `php artisan oppora:backup` | Consistent backup set: SQLite snapshot + matching CV files + verified manifest |
| `php artisan oppora:restore latest` | Restore a backup set; takes a safety copy first and rolls back on failure |
| `php artisan oppora:seed-performance` | Load-test data (1,000 opportunities, 50 students); never in production |
| `GET /health` | Health check for uptime monitoring (database and private storage) |

## Documentation

- [Deployment, backups and recovery](docs/deployment.md)
- [Authentication integration](docs/authentication.md)
