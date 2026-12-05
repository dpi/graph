ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-cli

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/

RUN chmod +x /usr/local/bin/install-php-extensions \
 && install-php-extensions pdo_mysql pdo_pgsql apcu \
 && apt-get update -qq && apt-get install -y -qq --no-install-recommends git unzip \
 && rm -rf /var/lib/apt/lists/*

RUN printf 'memory_limit=1G\napc.enable_cli=1\napc.shm_size=256M\n' > /usr/local/etc/php/conf.d/zz-app.ini

COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

WORKDIR /app

ENV PATH="/app/vendor/bin:${PATH}"
ENTRYPOINT ["entrypoint.sh"]
CMD ["sleep", "infinity"]
