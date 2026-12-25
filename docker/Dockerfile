# Stage 1: prebuild the Worker bundle so publishing from this image needs no
# Node runtime (CloudflareWorkersProvider prefers worker/dist/worker.mjs).
FROM node:22-alpine AS worker-builder
WORKDIR /worker
COPY worker/package.json worker/package-lock.json ./
# The dev dependencies bring the esbuild version locked by worker/. Install
# scripts are skipped: esbuild runs without its own, and workerd (pulled in by
# wrangler) has no musl build and is not needed here.
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY worker/ ./
RUN npm run build

FROM php:8.4-apache

# Microweber 2.0.23 requires PHP 8.4 with ext-intl and ext-sodium on top of
# the usual Laravel set; pdo_sqlite ships with the base image.
RUN apt-get update && apt-get install -y --no-install-recommends \
    git unzip libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype6-dev \
    libicu-dev libonig-dev libsodium-dev libcurl4-openssl-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" bcmath exif gd intl zip sodium pdo_mysql opcache \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

# Microweber 2.0.23 serves from the app root: index.php and userfiles/ live
# there (not under public/), and the root .htaccess needs AllowOverride All.
ENV APACHE_DOCUMENT_ROOT=/var/www/flareweber/app
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf '<Directory /var/www/flareweber/app>\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/flareweber.conf \
    && printf '# Defence in depth: the root .htaccess already blocks these, but the\n# app dir is a user volume and may be edited.\n<FilesMatch "^\\.">\n    Require all denied\n</FilesMatch>\n<DirectoryMatch "^/var/www/flareweber/app/(storage|vendor|config|bootstrap|database|src|tests)(/|$)">\n    Require all denied\n</DirectoryMatch>\n' >> /etc/apache2/conf-available/flareweber.conf \
    && a2enconf flareweber

# Same settings as the desktop runtime: limits for media uploads and long
# publishes, and errors go to the log. Libraries vendored by Microweber emit
# hundreds of deprecations on PHP 8.4 that would otherwise end up in the pages.
RUN printf 'memory_limit = 1024M\nmax_execution_time = 0\nupload_max_filesize = 64M\npost_max_size = 64M\ndisplay_errors = Off\nlog_errors = On\nerror_reporting = E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED\n' \
    > /usr/local/etc/php/conf.d/flareweber.ini

WORKDIR /var/www/flareweber

COPY . /var/www/flareweber/
COPY --from=worker-builder /worker/dist/worker.mjs /var/www/flareweber/worker/dist/worker.mjs

RUN chmod +x docker/entrypoint.sh

ENTRYPOINT ["docker/entrypoint.sh"]
CMD ["apache2-foreground"]
