#!/bin/sh
set -e
cd /var/www/html

case "$APP_KEY" in
  ""|__*) echo "ERROR: APP_KEY di file .env belum diisi. Minta kunci yang benar dari pembuat aplikasi."; exit 1 ;;
esac

echo "Menunggu database..."
i=0
until php -r 'new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT")?:3306).";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"));' 2>/dev/null; do
  i=$((i+1)); [ $i -ge 90 ] && { echo "ERROR: database tidak bisa dihubungi."; exit 1; }
  sleep 2
done

# volume storage baru kosong: pastikan struktur ada
mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
chown -R www-data:www-data storage bootstrap/cache

run() { su -s /bin/sh www-data -c "$*"; }

run "php artisan migrate --force"
run "php artisan app:catat-versi" || true
run "php artisan storage:link --force"
run "php artisan config:cache && php artisan route:cache && php artisan view:cache"

exec supervisord -c /etc/supervisord.conf
