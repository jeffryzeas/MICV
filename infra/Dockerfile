# syntax=docker/dockerfile:1
FROM node:22-alpine3.22 AS assets
WORKDIR /build
ENV PUPPETEER_SKIP_DOWNLOAD=true
COPY package.json package-lock.json ./
RUN --mount=type=secret,id=micv_build_ca,required=false \
    if [ -f /run/secrets/micv_build_ca ]; then export NODE_EXTRA_CA_CERTS=/run/secrets/micv_build_ca; fi; npm ci --ignore-scripts
COPY tailwind.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run css && npm prune --omit=dev --ignore-scripts

FROM php:8.4-fpm-alpine3.22 AS app
ENV DEBIAN_FRONTEND=noninteractive PUPPETEER_SKIP_DOWNLOAD=true PYTHONDONTWRITEBYTECODE=1
RUN --mount=type=secret,id=micv_build_ca,required=false \
    if [ -f /run/secrets/micv_build_ca ]; then export SSL_CA_CERT_FILE=/run/secrets/micv_build_ca; fi \
    && apk add --no-cache ca-certificates curl unzip git icu-libs libzip libpng libjpeg-turbo freetype oniguruma libxml2 chromium ffmpeg espeak-ng font-dejavu font-liberation python3 py3-pip libreoffice-writer libreoffice-calc libreoffice-impress \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev oniguruma-dev libxml2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j2 pdo_mysql bcmath mbstring intl gd zip pcntl opcache \
    && apk del .build-deps
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=assets /usr/local/bin/node /usr/local/bin/node
COPY --from=assets /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
WORKDIR /var/www/micv
COPY composer.json composer.lock ./
RUN --mount=type=secret,id=micv_build_ca,required=false \
    if [ -f /run/secrets/micv_build_ca ]; then export COMPOSER_CAFILE=/run/secrets/micv_build_ca; fi; composer install --no-dev --no-scripts --prefer-dist --no-interaction --optimize-autoloader
COPY . .
COPY --from=assets /build/public/css/tema.css public/css/tema.css
COPY --from=assets /build/node_modules node_modules
RUN --mount=type=secret,id=micv_build_ca,required=false \
    if [ -f /run/secrets/micv_build_ca ]; then export PIP_CERT=/run/secrets/micv_build_ca; fi \
    && python3 -m venv /opt/micv/tiktok && /opt/micv/tiktok/bin/pip install --no-cache-dir -r resources/tiktok/requirements.txt \
    && python3 -m venv /opt/micv/telegram && /opt/micv/telegram/bin/pip install --no-cache-dir -r resources/telegram-cv/requirements.txt \
    && python3 -m venv /opt/micv/pdf && /opt/micv/pdf/bin/pip install --no-cache-dir -r resources/driver/requirements.txt \
    && mkdir -p storage/app/private storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --no-scripts --optimize \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R u=rwX,g=rwX,o= storage bootstrap/cache
COPY infra/php.ini /usr/local/etc/php/conf.d/micv.ini
USER www-data
EXPOSE 9000
CMD ["php-fpm", "-F"]

FROM nginx:1.28-alpine AS web
COPY infra/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=assets /build/public /var/www/micv/public
EXPOSE 80
