# Image PHP 8.5-fpm de développement : Composer, console et PHPUnit.
# Aucun Node.js (AssetMapper).
FROM php:8.5-fpm

ARG UID=1000
ARG GID=1000

# opcache est intégré au noyau PHP depuis 8.5 (plus d'extension à installer)
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql zip gd \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY conf.d/dev.ini /usr/local/etc/php/conf.d/zz-dev.ini

# Utilisateur applicatif avec l'UID/GID de l'hôte (pas de fichiers root dans le dépôt)
RUN (getent group "${GID}" || groupadd -g "${GID}" app) \
    && useradd -u "${UID}" -g "${GID}" -m -d /home/app -s /bin/bash app \
    && mkdir -p /home/app/.composer/cache /var/www/html \
    && chown -R "${UID}:${GID}" /home/app /var/www/html

ENV COMPOSER_HOME=/home/app/.composer

# Raccourcis du shell interactif (pbc, mm, dmm, dfl, test, lint…)
COPY --chown=${UID}:${GID} bash_aliases /home/app/.bash_aliases
# bash charge ~/.bash_aliases via ~/.bashrc ; sh (dash) ne lit que le fichier désigné
# par ENV en mode interactif : les mêmes alias sont ainsi disponibles avec « exec php sh »
ENV ENV=/home/app/.bash_aliases

USER app
WORKDIR /var/www/html
