# we need a base image so FROM command tells which base image to use
# we build our image on top of base image node:22 here and name it as frontend
FROM node:22 AS frontend


#WORKDIR command sets the working directory inside the docker container
#if there is no /app directory then that directory is created
#every command after it will be running inside the /app directory
WORKDIR /app


# copies files from our local project to destination which is docker image
# package* means all that file that has package.json like a wild card
# ./ means the current working directory
# COPY <source> <destination>
COPY package*.json ./

# RUN executes a command while docker is building the image likenpm install -g npm@latest
#installs the dependencies mentioned in package.json file and package-lock.json file
# npm ci does not update package-lock.json file and is faster than npm install
#we do this because we want to install the dependencies before copying the rest of the files to leverage docker caching
#and we want docker to install the exact versions of dependencies mentioned in package-lock.json file everytime we build the image
RUN npm ci

COPY . .

RUN npm run build

FROM php:8.3-apache

RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libzip-dev \
    libicu-dev \
    libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        zip \
        intl \
        opcache \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/*.conf \
    && sed -ri 's/AllowOverride None/AllowOverride All/g' \
    /etc/apache2/apache2.conf \
    && a2enmod rewrite

WORKDIR /var/www/html

COPY . .

COPY --from=frontend /app/public/build ./public/build

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

RUN mkdir -p \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    && php artisan storage:link \
    && chown -R www-data:www-data storage bootstrap/cache

# Expose Apache port
EXPOSE 80

# Start Apache
CMD ["apache2-foreground"]
