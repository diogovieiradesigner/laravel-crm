FROM composer:2 AS composer

FROM php:8.3-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates curl libfreetype6-dev libicu-dev libjpeg62-turbo-dev \
        libpng-dev libzip-dev supervisor unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j2 bcmath calendar gd intl opcache pdo_mysql zip \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html
RUN curl --fail --silent --show-error --location --retry 3 \
        https://codeload.github.com/krayin/laravel-crm/tar.gz/ed6deebfcb8c616eaf352c893a10a6d8e666fc6e \
        --output /tmp/krayin.tar.gz \
    && tar -xzf /tmp/krayin.tar.gz --strip-components=1 \
    && rm /tmp/krayin.tar.gz \
    && touch .env \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && chown -R www-data:www-data storage bootstrap/cache

COPY apache.conf /etc/apache2/sites-available/000-default.conf
COPY supervisor.conf /etc/supervisor/conf.d/krayin.conf
COPY bootstrap.php start.sh /usr/local/share/krayin/
COPY dark-theme.css pipeline.css install-dark-theme.php pipeline.patch /usr/local/share/krayin/
COPY install-pescalead-brand.php brand.patch profile-menu.patch /usr/local/share/krayin/
COPY pescalead-brand/ /usr/local/share/krayin/pescalead-brand/
COPY instagram-profile.patch /usr/local/share/krayin/
RUN a2dismod mpm_event mpm_worker \
    && a2enmod mpm_prefork \
    && apache2ctl -t \
    && php -l /usr/local/share/krayin/bootstrap.php \
    && patch -p1 < /usr/local/share/krayin/pipeline.patch \
    && patch -p1 < /usr/local/share/krayin/brand.patch \
    && patch -p1 < /usr/local/share/krayin/profile-menu.patch \
    && patch -p1 < /usr/local/share/krayin/instagram-profile.patch \
    && php tests/pescalead-profile.php \
    && php tests/pescalead-dossier.php \
    && php -l routes/pescalead-instagram.php \
    && php /usr/local/share/krayin/install-pescalead-brand.php \
    && php /usr/local/share/krayin/install-dark-theme.php \
    && sh -n /usr/local/share/krayin/start.sh

ENV PORT=80
EXPOSE 80
CMD ["/bin/sh", "/usr/local/share/krayin/start.sh"]
