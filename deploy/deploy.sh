#!/usr/bin/env bash
#
# Short HR: deploy the latest code on the server.
#   sudo /var/www/hrms/deploy/deploy.sh
#
# Pulls the branch the server copy is on (normally main), installs dependencies, builds the frontend and
# restarts the background processes. Database migrations are NEVER run silently: when some are pending,
# the script lists them, takes a backup and asks before running them.
#
set -euo pipefail

APP_DIR=/var/www/hrms
APP_USER=www-data

as_app() { sudo -u "$APP_USER" -H "$@"; }
artisan() { as_app php "$APP_DIR/backend/artisan" "$@"; }
step() { printf '\n==> %s\n' "$*"; }

if [[ $EUID -ne 0 ]]; then
    echo "Run with sudo: sudo $0" >&2
    exit 1
fi

cd "$APP_DIR"
went_down=false
trap 'if $went_down; then echo "Deploy failed: the API is still in maintenance mode. Fix the problem, then run: sudo -u www-data php $APP_DIR/backend/artisan up" >&2; fi' ERR

step "Pulling the latest code ($(as_app git rev-parse --abbrev-ref HEAD))"
as_app git pull --ff-only
as_app git log --oneline -1

step "Installing backend dependencies"
cd "$APP_DIR/backend"
as_app composer install --no-dev --optimize-autoloader --no-interaction --no-progress

# "Sign in with Short" signs tokens with its own key pair, created once and kept between deploys.
if [[ ! -f storage/oauth-private.key ]]; then
    step "Creating the sign-in keys for other Short apps"
    artisan passport:keys
fi

step "Checking for database migrations"
pending=$(artisan migrate:status --pending --no-ansi 2>/dev/null | grep -c 'Pending' || true)
if [[ "$pending" -gt 0 ]]; then
    artisan migrate:status --pending
    echo
    read -r -p "$pending migration(s) pending. Take a backup and run them now? [y/N] " answer
    if [[ "$answer" =~ ^[Yy]$ ]]; then
        "$APP_DIR/deploy/backup.sh"
        artisan down --retry=60
        went_down=true
        artisan migrate --force
    else
        echo "Migrations NOT run. The new code may need them: run them before using the app."
    fi
else
    echo "No pending migrations."
fi

step "Caching configuration, routes, views and events"
artisan optimize

step "Restarting the queue worker"
artisan queue:restart

step "Building the frontend"
cd "$APP_DIR/frontend"
if [[ ! -f .env.production.local ]]; then
    echo "frontend/.env.production.local is missing (copy .env.production.example and fill it in)." >&2
    exit 1
fi
as_app npm ci --no-audit --no-fund
as_app npm run build

step "Restarting the frontend"
supervisorctl restart hrms-frontend

if $went_down; then
    artisan up
    went_down=false
fi

step "Health checks"
sleep 3
api_url=$(grep -E '^APP_URL=' "$APP_DIR/backend/.env" | cut -d= -f2- | tr -d '"' | sed 's#/*$##')
curl -fsS -o /dev/null -w "API      %{http_code}\n" "$api_url/up" || echo "API health check FAILED"
curl -fsS -o /dev/null -w "Frontend %{http_code}\n" http://127.0.0.1:3000/login || echo "Frontend health check FAILED"

echo
echo "Deployed."
