#!/usr/bin/env bash
# Deploys the API to SiteGround. Used by GitHub Actions and usable from a laptop.
# The code lives in <site>/laravel; only the contents of public/ are web accessible.
set -euo pipefail

HOST="${DEPLOY_HOST:-siteground-awards}"
SITE="${DEPLOY_SITE:-www/awards.dpdns.org}"

cd "$(dirname "$0")/.."

ssh "$HOST" "mkdir -p $SITE/laravel"

# Excluded paths are also protected from --delete, so the server keeps .env, storage and vendor.
rsync -az --delete \
    --exclude='/.git' --exclude='/.github' --exclude='/.env*' --exclude='/vendor' --exclude='/node_modules' \
    --exclude='/storage' --exclude='/tests' --exclude='/bootstrap/cache/*.php' --exclude='/public/storage' \
    --exclude='/public/hot' --exclude='/.agents' --exclude='/.claude' --exclude='/.codex' --exclude='/.mcp.json' --exclude='/boost.json' --exclude='/AGENTS.md' --exclude='/CLAUDE.md' \
    ./ "$HOST:$SITE/laravel/"

ssh "$HOST" bash -s -- "$SITE" <<'REMOTE'
set -euo pipefail
cd "$1/laravel"

test -f .env || { echo "Missing $PWD/.env on the server" >&2; exit 1; }
mkdir -p storage/framework/{cache/data,sessions,views} storage/logs storage/app/public bootstrap/cache

composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache

# public_html is not replaced: .well-known (used for SSL) has to survive.
rsync -a --exclude='index.php' --exclude='storage' --exclude='hot' public/ ../public_html/
sed "s#__DIR__\.'/\.\./#__DIR__.'/../laravel/#g" public/index.php > ../public_html/index.php

# SiteGround's placeholder page would otherwise be served at the root.
if [ -f ../public_html/Default.html ]; then mv ../public_html/Default.html ../Default.html.bak; fi
REMOTE
