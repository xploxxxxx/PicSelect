# PicSelect – Galerie, Admin und Hintergrunddienst (ein Image für web und worker)
# chromium erzeugt die PDFs (Karten, Listen) aus den Druckansichten
FROM php:8.3-apache

ARG DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      libvips-tools zbar-tools \
      chromium fonts-dejavu-core fonts-liberation \
      libjpeg62-turbo-dev libpng-dev libfreetype-dev libzip-dev \
 && docker-php-ext-configure gd --with-jpeg --with-freetype \
 && docker-php-ext-install -j"$(nproc)" gd exif zip pcntl opcache \
 && rm -rf /var/lib/apt/lists/*

# Apache: Port aus der Umgebung (Standard 8080), .htaccess erlauben, keine Versionsangaben
ENV APACHE_PORT=8080 TZ=Europe/Vienna
RUN a2enmod headers \
 && sed -ri 's/^Listen 80$/Listen ${APACHE_PORT}/' /etc/apache2/ports.conf \
 && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:${APACHE_PORT}>/' /etc/apache2/sites-available/000-default.conf \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY server/apache-picselect.conf /etc/apache2/conf-enabled/picselect.conf
COPY server/php.ini "$PHP_INI_DIR/conf.d/zz-picselect.ini"

COPY www/ /var/www/html/
COPY VERSION CHANGELOG.md /var/www/html/
RUN chown -R root:root /var/www/html && chmod -R a+rX,go-w /var/www/html

HEALTHCHECK --interval=60s --timeout=10s --start-period=20s \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1:" . getenv("APACHE_PORT") . "/robots.txt") === false ? 1 : 0);'
