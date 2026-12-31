FROM php:8.4-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-configure gd --with-jpeg \
 && docker-php-ext-install gd \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && sed -i 's/Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
 && sed -i 's/\*:80>/*:${PORT}>/' /etc/apache2/sites-available/000-default.conf

ENV PORT=10000 SILTRAG_DONNEES=/var/data
COPY . /var/www/html/

# Sans disque monté, chown échoue et le service ne démarre pas : aucune inscription n'est perdue en silence.
CMD ["sh", "-c", "chown www-data:www-data \"$SILTRAG_DONNEES\" && exec apache2-foreground"]
