#!/usr/bin/env bash
# Update OPPORA on the alwaysdata server (see docs/deployment.md).
#
# Usage:  bash scripts/deploy.sh <ref>
#   <ref> is a tag (v1.0-beta) or a remote branch (origin/feature/deployment).
#
# Before running it, upload the matching frontend build (public/build from
# `npm run build` on a development machine) to $OPPORA_BUILD_SRC
# (default: ~/oppora-build). The site is in maintenance mode while it runs,
# and a verified backup is taken before any migration.
set -euo pipefail

cd "$(dirname "$0")/.."
REF="${1:?Usage: bash scripts/deploy.sh <tag-or-origin/branch>}"
BUILD_SRC="${OPPORA_BUILD_SRC:-$HOME/oppora-build}"

[ -f .env ] || { echo "ERROR: .env is missing in $(pwd)"; exit 1; }
[ -f "$BUILD_SRC/manifest.json" ] || { echo "ERROR: no frontend build at $BUILD_SRC (upload public/build first)"; exit 1; }
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    echo "ERROR: tracked files were changed on the server. Nothing was deployed."; exit 1
fi

echo "== Maintenance mode on"
php artisan down --retry=60
trap 'echo "== Deploy failed: the site stays in maintenance mode. Fix the problem, then run: php artisan up"' ERR

echo "== Backup before changes"
php artisan oppora:backup --no-maintenance

echo "== Code: $REF"
git fetch --tags origin
git checkout --detach "$REF"
git log -1 --format='   %h %s'

echo "== Dependencies"
composer install --no-dev --optimize-autoloader --no-interaction

echo "== Frontend build"
rm -rf public/build.new
cp -R "$BUILD_SRC" public/build.new
rm -rf public/build
mv public/build.new public/build

echo "== Database migrations"
php artisan migrate --force

echo "== Caches"
php artisan optimize

trap - ERR
php artisan up
echo "== Done. Check: curl -fsS \"\$APP_URL/health\""
