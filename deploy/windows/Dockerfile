# Image produksi Bengkel Pro: php-fpm (alpine) + nginx + supervisord dalam satu container.
# Alpine dipilih karena paling kecil (~250 MB); satu container = satu layanan "app" saja di compose.
FROM php:8.4-fpm-alpine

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
COPY docker/ /tmp/docker/
RUN mv /tmp/docker/nginx.conf /etc/nginx/http.d/default.conf \
 && mv /tmp/docker/php.ini /usr/local/etc/php/conf.d/zz-bengkel.ini \
 && mv /tmp/docker/fpm.conf /usr/local/etc/php-fpm.d/zz-bengkel.conf \
 && mv /tmp/docker/supervisord.conf /etc/supervisord.conf \
 && mv /tmp/docker/entrypoint.sh /usr/local/bin/entrypoint.sh \
 && sed -i 's/\r$//' /usr/local/bin/entrypoint.sh && chmod +x /usr/local/bin/entrypoint.sh \
 && rm -rf /tmp/docker

WORKDIR /var/www/html
# vendor/ dan public/build sudah ada di konteks build (disiapkan build-paket.sh)
COPY --chown=www-data:www-data . .
RUN mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
