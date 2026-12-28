#!/bin/sh
# Railway start command (railway.json). Volumes are mounted only at runtime, so
# everything that touches /data happens here, not at build or pre-deploy time.
set -e

DATA="${RAILWAY_VOLUME_MOUNT_PATH:-/data}"

# Persistent folders on the volume: SQLite database, private CVs, backups.
mkdir -p "$DATA/private" "$DATA/backups"
[ -f "$DATA/database.sqlite" ] || touch "$DATA/database.sqlite"

# Back up before Railpack runs migrations, if the newest set is 20+ hours old.
# Nothing is serving yet, so no maintenance pause is needed. Never blocks start-up.
php artisan oppora:backup --max-age=20 --no-maintenance || echo "Start-up backup skipped or failed; see the log above."

# Laravel scheduler (hourly backup check) in the background.
php artisan schedule:work &

# Railpack's Laravel start-up: migrations, storage link, optimize, then FrankenPHP.
exec /start-container.sh
