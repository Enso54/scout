# Development image for the devbox (app and scheduler). Production will run PHP-FPM on a shared server instead.
FROM php:8.3-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libzip-dev libicu-dev mariadb-client \
    && docker-php-ext-install pdo_mysql zip intl bcmath \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
# Keep function arguments (a typed password, say) out of exception stack traces and logs. Set the same on the server.
RUN echo "zend.exception_ignore_args = On" > /usr/local/etc/php/conf.d/scout.ini

# Run as the host user, so vendor/, storage/ and anything artisan writes stay owned by you, not root.
ARG UID=1000
ARG GID=1000
RUN groupadd -g "${GID}" scout && useradd -m -u "${UID}" -g "${GID}" scout
USER scout
WORKDIR /app
