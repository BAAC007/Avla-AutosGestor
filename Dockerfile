FROM composer:2 AS dependencies
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

FROM --platform=linux/amd64 php:8.1-apache

RUN docker-php-ext-install mysqli pdo pdo_mysql

# Habilitar mod_rewrite y alias
RUN a2enmod rewrite alias

# Endurecimiento de PHP (sesiones, errores, cabeceras)
COPY docker/php-hardening.ini /usr/local/etc/php/conf.d/zz-hardening.ini

COPY --from=dependencies /app/vendor /var/www/html/vendor

# Copiar el proyecto (ver .dockerignore: no entran .git ni .env)
COPY . /var/www/html/

# Configurar Apache
RUN echo "ServerName localhost" >> /etc/apache2/apache2.conf \
 && echo "ServerTokens Prod" >> /etc/apache2/apache2.conf \
 && echo "ServerSignature Off" >> /etc/apache2/apache2.conf

# Crear VirtualHost con todas las rutas correctas
RUN cat > /etc/apache2/sites-available/000-default.conf << 'VHOST'
<VirtualHost *:80>
    DocumentRoot /var/www/html/Front
    <Directory /var/www/html/Front>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
        DirectoryIndex index.php index.html
    </Directory>

    Alias /api /var/www/html/Back
    <Directory /var/www/html/Back>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
        DirectoryIndex index.php
    </Directory>

    Alias /admin /var/www/html/Back/admin
    <Directory /var/www/html/Back/admin>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
        DirectoryIndex index.php
    </Directory>

    Alias /back-css /var/www/html/Back/css
    <Directory /var/www/html/Back/css>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    Alias /back-js /var/www/html/Back/js
    <Directory /var/www/html/Back/js>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
VHOST

RUN chmod -R 755 /var/www/html

EXPOSE 80
CMD ["apache2-foreground"]