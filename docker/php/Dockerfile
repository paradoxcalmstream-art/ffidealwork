# PHP-FPM 8.2 с необходимыми расширениями для ffideal
FROM php:8.2-fpm

# Установка системных зависимостей
RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libzip-dev \
    libicu-dev \
    libonig-dev \
    zip \
    unzip \
    curl \
    && rm -rf /var/lib/apt/lists/*

# Настройка и установка PHP расширений
RUN docker-php-ext-configure gd \
    --with-freetype \
    --with-jpeg

RUN docker-php-ext-install -j$(nproc) \
    mysqli \
    pdo \
    pdo_mysql \
    gd \
    zip \
    intl \
    mbstring \
    opcache

# Установка Composer (опционально, если нужен)
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Настройка PHP-FPM
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# Создание директории для логов
RUN mkdir -p /var/log/php && chown www-data:www-data /var/log/php

# Рабочая директория
WORKDIR /var/www/html

# Запуск PHP-FPM
CMD ["php-fpm"]

EXPOSE 9000
