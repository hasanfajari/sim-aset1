FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) pdo pdo_mysql gd zip

# Naikkan batas unggah & waktu eksekusi untuk Backup/Restore file besar
RUN { \
    echo "upload_max_filesize=100M"; \
    echo "post_max_size=105M"; \
    echo "memory_limit=256M"; \
    echo "max_execution_time=300"; \
} > /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/html
