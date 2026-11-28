#!/usr/bin/env bash
set -euo pipefail

main() {
    git pull --ff-only origin main
    composer install --no-dev --no-interaction --optimize-autoloader
    npm ci
    npm run build
    php artisan migrate --force
    php artisan optimize
    php artisan horizon:terminate
}

main "$@"
