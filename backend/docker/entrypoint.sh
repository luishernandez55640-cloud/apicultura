#!/usr/bin/env bash
set -e

PORT="${PORT:-8080}"

# Ajustar puerto dinámico de Railway en Apache
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Garantizar estructura de storage y permisos en contenedor efímero
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

# Optimizar cachés de Laravel con las variables reales de entorno
php artisan config:clear || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Ejecutar migraciones en producción si está habilitado (por defecto: true)
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force
fi

# Ejecutar seeder inicial solo si el administrador lo activa explícitamente
if [ "${RUN_SEEDER:-false}" = "true" ]; then
    php artisan db:seed --force
fi

exec apache2-foreground
