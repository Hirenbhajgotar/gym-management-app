#!/bin/bash
set -e

# Never leave the site stuck in maintenance mode, even when a later step fails
# (for example an OOM-killed `npm run build`). The old build assets are kept
# because `git reset --hard` does not touch ignored files, so bringing the app
# back up is safer than a full outage.
cleanup() {
    status=$?

    if [ "$status" -ne 0 ]; then
        echo "❌ Deployment failed (exit $status). Bringing the application back up..."
        php artisan up || true
    fi

    exit "$status"
}

trap cleanup EXIT

echo "Deployment started ..."

# Turn ON Maintenance Mode or return true
# if already is in maintenance mode
(php artisan down) || true

# Pull the latest version of the app
echo "Pulling latest version of the app..."
# git pull origin main
git fetch origin main
git reset --hard origin/main

# Install composer dependencies
echo "Installing Composer dependencies..."
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev

# Clear caches before any step that can fail. Filament caches the discovered
# panel components in bootstrap/cache/filament/panels/*.php, and that cache is
# not touched by `optimize:clear`. A resource or page deleted in this release
# would otherwise stay in the cache and break route registration with
# "Class not found" on the next request.
echo "Clearing caches..."
php artisan optimize:clear
php artisan filament:optimize-clear

# Install npm dependencies
echo "Installing npm dependencies..."
npm install
npm run build

# Run database migrations
echo "Running database migrations..."
php artisan migrate --force

# Rebuild the route cache from current route definitions so a renamed
# controller never leaves a stale bare action in the cached route file.
echo "Rebuilding route cache..."
php artisan route:clear
php artisan route:cache

# Running database seeder for roles and permissions
echo "Running database seeder for roles and permissions..."
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan db:seed --class=PermissionDescriptionSeeder --force

# Restart queue workers after deployment
echo "Restarting queue workers..."
php artisan queue:restart || true
sudo supervisorctl reread || true
sudo supervisorctl update || true
sudo supervisorctl restart laravel-worker:* || true

# Recreate cache
echo "Recreating cache..."
php artisan optimize
php artisan filament:optimize || true

# Set proper permissions
echo "🔒 Setting permissions..."
sudo chown -R www-data:www-data storage bootstrap/cache || true
sudo chmod -R 775 storage bootstrap/cache || true

# Restart PHP-FPM (adjust version if needed)
echo "🔄 Restarting PHP-FPM..."
sudo systemctl restart php8.3-fpm || sudo systemctl restart php8.2-fpm || sudo systemctl restart php8.4-fpm || sudo systemctl restart php-fpm || true

# Turn OFF Maintenance mode
echo "Turning OFF Maintenance mode..."
php artisan up

echo "Deployment finished!"
