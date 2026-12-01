#!/usr/bin/env bash
set -e

PORT="${PORT:-8080}"

# 1. Ajustar puerto dinámico de Railway en Apache (idempotente ante reinicios)
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# 2. Garantizar estructura de storage, caché y permisos
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache database
chown -R www-data:www-data storage bootstrap/cache database
chmod -R 775 storage bootstrap/cache database

# 3. Valores por defecto inteligentes para Railway
export APP_ENV="${APP_ENV:-production}"
export APP_DEBUG="${APP_DEBUG:-false}"
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"

if [ -z "${APP_URL:-}" ] && [ -n "${RAILWAY_PUBLIC_DOMAIN:-}" ]; then
    export APP_URL="https://${RAILWAY_PUBLIC_DOMAIN}"
fi

if [ -z "${FRONTEND_URL:-}" ] && [ -n "${APP_URL:-}" ]; then
    export FRONTEND_URL="${APP_URL}"
fi

if [ -z "${CORS_ALLOWED_ORIGINS:-}" ] && [ -n "${APP_URL:-}" ]; then
    export CORS_ALLOWED_ORIGINS="${APP_URL}"
fi

# Generar APP_KEY de respaldo si no se definió en Railway (se recomienda fijarla en Variables)
if [ -z "${APP_KEY:-}" ]; then
    echo "[entrypoint] ADVERTENCIA: APP_KEY no definida en Variables de Railway. Generando clave temporal." >&2
    export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
fi

# 4. Auto-detección de base de datos de Railway (MySQL / PostgreSQL / respaldo SQLite)
if [ -z "${DB_URL:-}" ] && [ -n "${MYSQL_URL:-}" ]; then
    export DB_CONNECTION="${DB_CONNECTION:-mysql}"
    export DB_URL="${MYSQL_URL}"
elif [ -z "${DB_URL:-}" ] && [ -n "${DATABASE_URL:-}" ]; then
    export DB_URL="${DATABASE_URL}"
    if [ -z "${DB_CONNECTION:-}" ]; then
        case "${DATABASE_URL}" in
            postgres://*|postgresql://*) export DB_CONNECTION="pgsql" ;;
            mysql://*) export DB_CONNECTION="mysql" ;;
        esac
    fi
elif [ -z "${DB_HOST:-}" ] && [ -n "${MYSQLHOST:-}" ]; then
    export DB_CONNECTION="${DB_CONNECTION:-mysql}"
    export DB_HOST="${MYSQLHOST}"
    export DB_PORT="${MYSQLPORT:-3306}"
    export DB_DATABASE="${MYSQLDATABASE:-railway}"
    export DB_USERNAME="${MYSQLUSER:-root}"
    export DB_PASSWORD="${MYSQLPASSWORD:-}"
elif [ -z "${DB_HOST:-}" ] && [ -n "${PGHOST:-}" ]; then
    export DB_CONNECTION="${DB_CONNECTION:-pgsql}"
    export DB_HOST="${PGHOST}"
    export DB_PORT="${PGPORT:-5432}"
    export DB_DATABASE="${PGDATABASE:-railway}"
    export DB_USERNAME="${PGUSER:-postgres}"
    export DB_PASSWORD="${PGPASSWORD:-}"
fi

if [ -z "${DB_CONNECTION:-}" ] || [ "${DB_CONNECTION}" = "sqlite" ]; then
    export DB_CONNECTION="sqlite"
    export DB_DATABASE="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    touch "${DB_DATABASE}"
    chown www-data:www-data "${DB_DATABASE}"
    chmod 664 "${DB_DATABASE}"
fi

# 5. Optimizar cachés de Laravel con las variables reales de entorno
php artisan config:clear || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 6. Ejecutar migraciones automáticamente
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force
fi

# 7. Ejecutar seeder automáticamente SOLO si la base está vacía (o si RUN_SEEDER=true)
if [ "${RUN_SEEDER:-false}" = "true" ]; then
    php artisan db:seed --force
elif [ "${AUTO_SEED_IF_EMPTY:-true}" = "true" ]; then
    USER_COUNT=$(php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        try {
            echo Illuminate\Support\Facades\DB::table("users")->count();
        } catch (Throwable $e) {
            echo "-1";
        }
    ')
    if [ "${USER_COUNT}" = "0" ]; then
        echo "[entrypoint] Base de datos vacía detectada. Cargando usuarios y datos iniciales..."
        php artisan db:seed --force
    fi
fi

exec apache2-foreground
