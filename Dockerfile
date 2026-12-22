# 1. Interface Vue + Tailwind
FROM node:26-alpine AS front
WORKDIR /front
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
RUN npm run build

# 2. Dépendances PHP (Slim)
FROM composer:2 AS vendor
WORKDIR /app
COPY api/composer.json api/composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader

# 3. Site final : Apache + PHP, sans les outils de construction
FROM php:8.6-apache
# L'image PHP 8.6 n'inclut plus mbstring : on l'ajoute avec le pilote MariaDB.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install mbstring pdo_mysql \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && echo 'expose_php=Off' > "$PHP_INI_DIR/conf.d/deja-vu.ini" \
    && a2enmod headers rewrite \
    && sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
WORKDIR /var/www/app
COPY api/public ./public
COPY api/src ./src
COPY api/bin ./bin
COPY --from=vendor /app/vendor ./vendor
COPY --from=front /front/dist ./public
RUN mkdir -p /var/www/data && chown www-data:www-data /var/www/data
USER www-data
EXPOSE 8080
# La base est mise à niveau avant de servir le site.
CMD ["sh", "-c", "php bin/migrer.php && exec apache2-foreground"]
