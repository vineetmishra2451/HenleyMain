#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-10000}"

# Bind Apache dynamically to Render's $PORT
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

cd /var/www/html

# Default APP_URL to Render's auto-injected external URL when not explicitly overridden
if [ -z "${APP_URL:-}" ] && [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
  export APP_URL="${RENDER_EXTERNAL_URL}"
fi

# Normalize APP_KEY to a valid 32-byte base64 key if Render generated an arbitrary secret string
if [ -n "${APP_KEY:-}" ] && [[ "${APP_KEY}" != base64:* ]] && [ "${#APP_KEY}" -ne 32 ]; then
  export APP_KEY="$(php -r 'echo "base64:" . base64_encode(hash("sha256", getenv("APP_KEY"), true));')"
fi

# Clear any stale cached provider/package manifests and rebuild for production --no-dev
rm -f bootstrap/cache/*.php
php artisan package:discover --ansi

# Link public storage
php artisan storage:link --force || true

# Run database migrations safely
php artisan migrate --force

# First-boot initialization: seed core roles, admin account, categories & catalog
# ONLY when the users table is completely empty
USER_COUNT=$(php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo App\Models\User::count();
' 2>/dev/null || echo "1")

if [ "${USER_COUNT}" = "0" ]; then
  echo "[Henley] Fresh database detected — seeding core structure & catalog..."
  php artisan db:seed --force
  php artisan henley:clean-test-data --force
  echo "[Henley] Clean production seed complete."
else
  # Run one-time v2 cleanup if not yet applied (wipes seeded fake vendors, demo users, journal posts & banners once)
  CLEANED_V2=$(php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo (string) (App\Models\Setting::where("key", "initial_demo_cleanup_v2")->value("value") ?? "0");
' 2>/dev/null || echo "1")

  if [ "${CLEANED_V2}" != "1" ]; then
    echo "[Henley] Applying one-time production cleanup (removing fake vendors & demo data)..."
    php artisan henley:clean-test-data --force
  fi
fi

# Cache config, routes, views & Filament components
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:optimize || true

# Ensure storage permissions remain valid for Apache worker
chown -R www-data:www-data storage bootstrap/cache

echo "[Henley] Starting Apache on port ${PORT} (PANEL_ROUTING_MODE=${PANEL_ROUTING_MODE:-path}, APP_URL=${APP_URL:-unset})..."
exec apache2-foreground
