# Stage 1: Base compartilhada (PHP 8.5 + FrankenPHP + extensões)
FROM dunglas/frankenphp:1-php8.5-alpine AS base

RUN apk add --no-cache \
    bash \
    curl \
    git \
    unzip \
    tzdata \
    && install-php-extensions \
        pdo_pgsql \
        pgsql \
        zip \
        intl \
        bcmath \
        mbstring \
        pcntl \
        opcache \
        redis

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Stage 2: Desenvolvimento (Node/npm apenas para chokidar + --watch)
FROM base AS dev

RUN apk add --no-cache nodejs npm

COPY docker/php/php.dev.ini /usr/local/etc/php/conf.d/99-nossovoto.ini

# Stage 3: Build de assets estáticos (Vite + Tailwind v4)
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json vite.config.js ./
COPY resources ./resources
COPY public ./public
COPY app ./app

RUN npm ci && npm run build

# Stage 4: Produção (imagem enxuta sem Node, com OPcache rígido e classmap autoritativo)
FROM base AS prod

COPY docker/php/php.prod.ini /usr/local/etc/php/conf.d/99-nossovoto.ini
COPY . /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p \
        storage/framework/sessions \
        storage/framework/views \
        storage/framework/cache \
        storage/framework/testing \
        storage/logs \
        bootstrap/cache \
    && composer install \
        --no-dev \
        --prefer-dist \
        --no-interaction \
        --optimize-autoloader \
        --classmap-authoritative

ENV SERVER_NAME=:8000 \
    OCTANE_SERVER=frankenphp \
    OCTANE_WORKERS=auto \
    OCTANE_MAX_REQUESTS=500

EXPOSE 8000

HEALTHCHECK --interval=15s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8000/up || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["sh", "-c", "exec php artisan octane:frankenphp --host=0.0.0.0 --port=8000 --workers=${OCTANE_WORKERS:-auto} --max-requests=${OCTANE_MAX_REQUESTS:-500}"]

# Stage 5: Produção All-in-One para Fly.io (1 Machine 512 MB com supervisord)
FROM prod AS fly

RUN apk add --no-cache \
    supervisor \
    redis \
    && mkdir -p /data/redis

COPY docker/fly/supervisord.conf /etc/supervisord.conf
COPY docker/fly/crontab /etc/crontabs/root

RUN chmod 0600 /etc/crontabs/root

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]
