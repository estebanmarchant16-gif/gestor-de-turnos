FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --ignore-platform-req=ext-pdo_mysql
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative --ignore-platform-req=ext-pdo_mysql

FROM php:8.3-apache AS app
RUN docker-php-ext-install pdo_mysql opcache \
    && a2enmod rewrite \
    && sed -i 's#/var/www/html#/var/www/app/public#g' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/app/public>\n    AllowOverride All\n    Require all granted\n</Directory>\n' \
        > /etc/apache2/conf-enabled/app.conf \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
WORKDIR /var/www/app
COPY --from=vendor /app .
COPY docker/entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint
ENTRYPOINT ["app-entrypoint"]
CMD ["apache2-foreground"]

# Demo pública en un solo contenedor, con la base de datos dentro. Todo es desechable: cada
# arranque empieza con los datos de ejemplo. Va al final porque Render construye la última etapa.
FROM app AS demo
RUN apt-get update \
    && apt-get install -y --no-install-recommends mariadb-server \
    && rm -rf /var/lib/apt/lists/* \
    && printf 'ServerName localhost\nStartServers 2\nMinSpareServers 1\nMaxSpareServers 3\nMaxRequestWorkers 12\n' \
        > /etc/apache2/conf-enabled/demo.conf
COPY docker/demo.cnf /etc/mysql/mariadb.conf.d/99-demo.cnf
COPY docker/demo-entrypoint.sh /usr/local/bin/demo-entrypoint
RUN chmod +x /usr/local/bin/demo-entrypoint
ENV APP_ENV=production DEMO_MODE=true DB_HOST=127.0.0.1 DB_NAME=turnos DB_USER=turnos DB_PASSWORD=turnos PORT=80
ENTRYPOINT ["demo-entrypoint"]
CMD ["apache2-foreground"]
