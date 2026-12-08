# syntax=docker/dockerfile:1
#
# El Pescador en un contenedor: nginx + php-fpm (serversideup/php), PHP 8.3.
# Tres etapas: dependencias de PHP, assets de Vite y la imagen final.
# Detalle y decisiones en docs/DOCKER-TECNICO.md.

ARG PHP_VERSION=8.3

# --- Base: PHP con las extensiones que el sistema usa ---
FROM serversideup/php:${PHP_VERSION}-fpm-nginx AS base

USER root
# gd con freetype/jpeg/webp: QR, foto del carnet y texto girado de la guía.
# intl, bcmath: Laravel. pdo_pgsql y zip ya vienen.
RUN install-php-extensions gd intl bcmath
USER www-data

# --- Dependencias de PHP (sin las de desarrollo) ---
FROM base AS vendor

COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# --- Assets de Vite ---
FROM node:22-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci

COPY . .
# app.css hace @source sobre las vistas de paginación de vendor/.
COPY --from=vendor /var/www/html/vendor ./vendor

# Reverb en el navegador: Vite GRABA estas variables en el JS al compilar. En Coolify van
# como «Build Variable»; cambiarlas exige redesplegar. Vacías: el panel anda sin el aviso de
# aprobación. Ver docs/modulos/TIEMPO-REAL.md.
ARG VITE_REVERB_APP_KEY=""
ARG VITE_REVERB_HOST=""
ARG VITE_REVERB_PORT="443"
ARG VITE_REVERB_SCHEME="https"
ENV VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY} \
    VITE_REVERB_HOST=${VITE_REVERB_HOST} \
    VITE_REVERB_PORT=${VITE_REVERB_PORT} \
    VITE_REVERB_SCHEME=${VITE_REVERB_SCHEME}

RUN npm run build

# --- Imagen final ---
FROM base AS final

# nginx escucha en el 8000 (la imagen trae 8080): es el puerto que se expone en Coolify.
# Reverb, adentro, en 127.0.0.1:8080: nginx le pasa /app/ y Laravel le publica directo.
ENV NGINX_HTTP_PORT=8000 \
    REVERB_SERVER_HOST=127.0.0.1 \
    REVERB_SERVER_PORT=8080
EXPOSE 8000

# Reverb como un servicio más de s6 (lo levanta y lo reinicia) y su paso por nginx. Se anota en
# user-bundles.d: en s6-rc.d/user (lo viejo) el contenedor no arranca como www-data (04/12/2026).
USER root
COPY --chmod=755 docker/s6-overlay/s6-rc.d/reverb /etc/s6-overlay/s6-rc.d/reverb
COPY docker/s6-overlay/user-bundles.d/user/contents.d/reverb /etc/s6-overlay/user-bundles.d/user/contents.d/reverb
COPY docker/nginx/reverb.conf /etc/nginx/server-opts.d/reverb.conf
USER www-data

COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build

# storage/ no viaja en la imagen (.dockerignore): se arma vacía.
# storage/fonts es la caché de fuentes de DomPDF, y tiene que poder escribirse.
RUN mkdir -p \
        storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/logs storage/fonts bootstrap/cache \
    && composer dump-autoload --optimize --no-dev --no-interaction
