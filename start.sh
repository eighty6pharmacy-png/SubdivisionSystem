#!/bin/bash

echo "Running optimizations and migrations..."
php artisan optimize:clear
php artisan migrate --force

echo "Linking public storage and preparing upload folders..."
mkdir -p storage/app/public/incidents/videos
php artisan storage:link --force
chmod -R a+rX storage/app/public

echo "🚀 Starting Laravel Queue Worker..."
php artisan queue:work --sleep=3 --tries=3 &

echo "⏰ Starting Laravel Scheduler..."
php artisan schedule:work &

echo "🌐 Starting Web Server..."
# Check if Nixpacks generated the production Nginx config
if [ -f /assets/nginx.conf ]; then
    echo "Detected Nginx config. Applying upload limits and starting PHP-FPM and Nginx..."
    if grep -q "client_max_body_size" /assets/nginx.conf; then
        sed -i 's/client_max_body_size[[:space:]]\+[^;]*;/client_max_body_size 110M;/g' /assets/nginx.conf
    else
        sed -i 's/http[[:space:]]*{/http {\n    client_max_body_size 110M;/' /assets/nginx.conf
    fi
    php-fpm -d upload_max_filesize=105M -d post_max_size=110M -d max_execution_time=120 -d memory_limit=256M -y /assets/php-fpm.conf &
    nginx -c /assets/nginx.conf
else
    echo "No Nginx config found. Falling back to Artisan Serve..."
    php -d upload_max_filesize=105M -d post_max_size=110M -d max_execution_time=120 -d memory_limit=256M artisan serve --host=0.0.0.0 --port=$PORT
fi
