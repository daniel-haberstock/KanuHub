FROM php:8.2-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev libjpeg62-turbo-dev libfreetype6-dev libzip-dev libgmp-dev \
        mariadb-client apache2-utils unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mysqli gd zip gmp bcmath exif \
    && rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite headers \
    && rm -f /etc/apache2/sites-enabled/000-default.conf

COPY vhosts.conf /etc/apache2/sites-enabled/kanuhub.conf
COPY php.ini     /usr/local/etc/php/conf.d/kanuhub.ini
COPY entrypoint.sh /usr/local/bin/kanuhub-entrypoint
RUN chmod +x /usr/local/bin/kanuhub-entrypoint \
    && mkdir -p /var/www/sessions && chown www-data:www-data /var/www/sessions


EXPOSE 8090 8091
ENTRYPOINT ["kanuhub-entrypoint"]
CMD ["apache2-foreground"]
