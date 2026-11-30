# Image produksi Bengkel Pro (multi-stage): composer + node membangun vendor/ dan public/build,
# lalu runtime php-fpm (alpine) + nginx + supervisord dalam satu container.
# Konteks build = ROOT repo:  docker build -f deploy/windows/Dockerfile .
# Tidak ada .env / rahasia di dalam image; APP_KEY dan sandi DB hanya masuk saat runtime lewat compose.

FROM composer:2 AS composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs --no-interaction
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts --ignore-platform-reqs

FROM node:22-alpine AS node
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY . .
RUN npm run build

# Runtime. Alpine dipilih karena paling kecil; satu container = satu layanan "app" saja di compose.
FROM php:8.4-fpm-alpine
LABEL org.opencontainers.image.source="https://github.com/RFer7935/laravelbengkel" \
      org.opencontainers.image.title="Bengkel Pro"

ADD --chmod=0755 https://github.com/mlocati/docker-php-extension-installer/releases/download/2.13.4/install-php-extensions /usr/local/bin/
# mariadb-client dipakai fitur backup/restore di aplikasi (exec mysqldump/mysql);
# mariadb-connector-c = plugin caching_sha2_password (login MySQL 8.4); wrapper membungkam pesan "Deprecated program name"
RUN apk add --no-cache nginx supervisor mariadb-client mariadb-connector-c tzdata \
 && install-php-extensions pdo_mysql gd zip bcmath intl exif opcache \
 && ln -sf /usr/share/zoneinfo/Asia/Jakarta /etc/localtime && echo "Asia/Jakarta" > /etc/timezone \
 && rm -rf /var/cache/apk/* /tmp/*

RUN printf '#!/bin/sh\nexec /usr/bin/mariadb-dump --skip-ssl "$@"\n' > /usr/local/bin/mysqldump \
 && printf '#!/bin/sh\nexec /usr/bin/mariadb --skip-ssl "$@"\n' > /usr/local/bin/mysql \
 && chmod +x /usr/local/bin/mysqldump /usr/local/bin/mysql
COPY deploy/windows/docker/ /tmp/docker/
RUN mv /tmp/docker/nginx.conf /etc/nginx/http.d/default.conf \
 && mv /tmp/docker/php.ini /usr/local/etc/php/conf.d/zz-bengkel.ini \
 && mv /tmp/docker/fpm.conf /usr/local/etc/php-fpm.d/zz-bengkel.conf \
 && mv /tmp/docker/supervisord.conf /etc/supervisord.conf \
 && mv /tmp/docker/entrypoint.sh /usr/local/bin/entrypoint.sh \
 && sed -i 's/\r$//' /usr/local/bin/entrypoint.sh && chmod +x /usr/local/bin/entrypoint.sh \
 && rm -rf /tmp/docker

# versi rilis (tag git) ditampilkan di aplikasi; dibaca config('app.version')
ARG APP_VERSION=dev
ENV APP_VERSION=$APP_VERSION

WORKDIR /var/www/html
# kode aplikasi dari konteks (dibersihkan Dockerfile.dockerignore), vendor dari stage composer, aset dari stage node
COPY --chown=www-data:www-data . .
COPY --from=composer --chown=www-data:www-data /app/vendor ./vendor
COPY --from=node --chown=www-data:www-data /app/public/build ./public/build
RUN mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
