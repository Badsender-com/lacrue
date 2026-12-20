# Image unique de LaCrue : application (Apache), planificateur et worker.
# Sert au développement et aux instances autonomes. L'instance La Crue tourne
# sur l'application PHP native de Clever Cloud (ADR 005), pas sur cette image.
FROM php:8.3-apache@sha256:dc07abfeed4c3b80ab0e1d73a12f1823b0078b762d1976e31b58105ab1695fe4

# GD (JPEG, PNG, WebP) : réduction et réencodage des images servies par l'instance (T39, ADR 019),
# comme sur l'application PHP de Clever Cloud où GD est chargée par défaut.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libpq-dev libzip-dev libjpeg62-turbo-dev libpng-dev libwebp-dev unzip git \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install intl pdo_pgsql zip pcntl opcache gd \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 /usr/bin/composer /usr/bin/composer

# Apache sert public/ et accepte les réécritures de Laravel.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && a2enmod rewrite headers

# En développement, le code est monté depuis le poste : www-data prend l'UID
# de l'utilisateur pour que les fichiers créés lui appartiennent.
ARG UID=1000
ARG GID=1000
RUN groupmod -o -g ${GID} www-data && usermod -o -u ${UID} -g ${GID} www-data \
    && mkdir -p /data && chown www-data:www-data /data

WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --optimize-autoloader \
    && rm -rf /root/.composer

COPY docker/entrypoint.sh /usr/local/bin/lacrue-entrypoint
RUN chmod +x /usr/local/bin/lacrue-entrypoint

# Image de développement uniquement (la production tourne sur Clever Cloud, sans Docker).
# Apache démarre en root pour écouter le port 80, ses processus servent en www-data ;
# le script d'entrée lance les commandes de l'application en www-data.
# nosemgrep: dockerfile.security.missing-user-entrypoint.missing-user-entrypoint
ENTRYPOINT ["lacrue-entrypoint"]
# nosemgrep: dockerfile.security.missing-user.missing-user
CMD ["apache2-foreground"]
