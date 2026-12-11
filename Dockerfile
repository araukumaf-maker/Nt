FROM php:8.3-apache

RUN a2enmod rewrite \
    && sed -ri -e 's!/var/www/html!/var/www/html!g' /etc/apache2/sites-available/*.conf \
    && printf '<Directory /var/www/html>\n    Options -Indexes +FollowSymLinks\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/ntabhay.conf \
    && a2enconf ntabhay

RUN printf 'upload_max_filesize = 32M\npost_max_size = 36M\n' > /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/html
COPY . /var/www/html

RUN mkdir -p /var/www/html/data /var/www/html/assets/uploads \
    && chown -R www-data:www-data /var/www/html/data /var/www/html/assets/uploads \
    && chmod -R 755 /var/www/html/data /var/www/html/assets/uploads

EXPOSE 8080

CMD ["sh", "-c", "PORT=${PORT:-8080}; sed -i \"s/Listen 80/Listen ${PORT}/\" /etc/apache2/ports.conf && sed -i \"s/:80/:${PORT}/\" /etc/apache2/sites-available/000-default.conf && apache2-foreground"]
