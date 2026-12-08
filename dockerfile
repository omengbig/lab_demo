# Pinned to a patched release (8.5.12 fixes CVE-2026-109618 / CVE-2026-109619 "PHP2Shell").
# To update: bump the version here, then run `docker compose build --pull`.
FROM php:8.5.12-apache

# Install system dependencies, PHP extensions (pdo_mysql, zip, gd), and Node.js 22
RUN apt-get update && apt-get install -y \
    curl \
    git \
    unzip \
    libzip-dev \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y nodejs \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql zip gd \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Point Apache DocumentRoot to Laravel's public/ directory
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Hardening: upload progress tracking is unused by the app and is a mitigation
# listed in PHP's advisory for CVE-2026-109619
RUN echo "session.upload_progress.enabled=0" > /usr/local/etc/php/conf.d/zz-security.ini

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
