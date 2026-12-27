FROM php:8.2-apache

RUN docker-php-ext-install mysqli \
    && a2enmod rewrite headers \
    && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && sed -ri 's@^(\s*CustomLog\s+\S+)\s+.*@\1 "%a %t %m %U %>s %b"@' /etc/apache2/sites-available/*.conf /etc/apache2/conf-available/other-vhosts-access-log.conf \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY . /var/www/html/

# Checkouts can have a restrictive umask. The unprivileged Apache worker
# must be able to read the application and traverse the asset directories.
RUN chmod 644 "$PHP_INI_DIR/conf.d/zz-app.ini" \
    && chmod -R a+rX /var/www/html \
    && mkdir -p /var/www/html/assets/uploads \
    && chown -R www-data:www-data /var/www/html/assets/uploads
