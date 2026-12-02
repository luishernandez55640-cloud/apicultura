# ==============================================================================
# Stage 1: Compilar Frontend SPA (Angular 22 + Bootstrap 5)
# ==============================================================================
FROM node:22-alpine AS frontend-builder

WORKDIR /app/frontend

COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci

COPY frontend/ ./

# Compilación de producción (usa environment.prod.ts con apiUrl: '/api' en el mismo dominio)
RUN npm run build -- --configuration production

# ==============================================================================
# Stage 2: Backend Laravel 13 + Apache sirviendo API (/api) y SPA (/)
# ==============================================================================
FROM php:8.4-apache

# Dependencias del sistema para Laravel 13, PhpSpreadsheet, FPDF, MySQL, PostgreSQL y SQLite
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    curl \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libzip-dev \
    libxml2-dev \
    libicu-dev \
    libpq-dev \
    libonig-dev \
    libsqlite3-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        pdo_pgsql \
        pdo_sqlite \
        gd \
        zip \
        mbstring \
        xml \
        bcmath \
        intl \
        opcache \
    && a2enmod rewrite headers deflate \
    && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
    && printf "ServerTokens Prod\nServerSignature Off\nHeader always unset X-Powered-By\n" > /etc/apache2/conf-available/security-hardening.conf \
    && echo "expose_php = Off" > /usr/local/etc/php/conf.d/security.ini \
    && a2enconf servername security-hardening \
    && rm -rf /var/lib/apt/lists/*

# Configurar Apache apuntando a /public de Laravel
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && sed -ri -e 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Instalar Composer 2
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copiar dependencias PHP primero para aprovechar caché de Docker
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# Copiar código del backend Laravel
COPY backend/ ./

# Copiar el frontend Angular compilado a /public (renombrando index.html a spa.html para que Laravel controle el fallback SPA)
COPY --from=frontend-builder /app/frontend/dist/frontend/browser/ /var/www/html/public/
RUN if [ -f /var/www/html/public/index.html ]; then \
        mv /var/www/html/public/index.html /var/www/html/public/spa.html; \
    fi

# Generar autoloader optimizado y permisos de Laravel
RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache database \
    && chown -R www-data:www-data storage bootstrap/cache database \
    && chmod -R 775 storage bootstrap/cache database

# Entrypoint dinámico para Railway ($PORT, DB auto-config, migraciones y seed automático)
COPY backend/docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
