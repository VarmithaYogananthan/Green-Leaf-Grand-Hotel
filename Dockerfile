FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql && a2enmod headers rewrite
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
 && chown www-data:www-data image \
 && printf '<Directory /var/www/html>\nAllowOverride All\n</Directory>\n' > /etc/apache2/conf-enabled/hotel.conf
