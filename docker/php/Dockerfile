ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-cli

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=ghcr.io/php/pie:bin /pie /usr/local/bin/pie
ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/

# The PECL releases of APCu and phpredis do not build on PHP 8.6, so the PHP 8.6 image builds both
# from the upstream development branches. The branches are installed with PIE. install-php-extensions
# builds from package.xml, which fails for both branches. PECL rejects the APCu -dev version, and the
# phpredis archive does not contain the liblzf files that package.xml lists.
# The PHP 8.6 image does not include mbstring, which PHPUnit and the Bolt client for Neo4j need.
# The other images pin phpredis to 6.3.0. install-php-extensions builds phpredis 6.4.0 with the phpser
# serializer, and the build fails because the PHP image has no php_phpser_api.h.
ARG PHP_VERSION
RUN chmod +x /usr/local/bin/install-php-extensions \
 && if [ "$PHP_VERSION" = 8.6 ]; then \
      install-php-extensions pdo_mysql pdo_pgsql mbstring \
      && apt-get update -qq && apt-get install -y -qq --no-install-recommends $PHPIZE_DEPS libtool unzip \
      && pie install phpredis/phpredis:dev-develop \
      && pie install apcu/apcu:dev-master \
      && php -m | grep -qx redis \
      && php -m | grep -qx apcu; \
    else \
      install-php-extensions pdo_mysql pdo_pgsql redis-6.3.0 apcu; \
    fi \
 && apt-get update -qq && apt-get install -y -qq --no-install-recommends git unzip \
 && rm -rf /var/lib/apt/lists/*

# ext-ladybug, for LadybugDB (crazy-goat/ladybug-php uses it when loaded), built with PIE against
# liblbug, the embedded engine, linked in statically: nothing to install at runtime, and none of the
# crashes a dynamically linked liblbug has on Linux. liblbug is pinned because the client accepts
# only the 0.19 series. Build needs a C/C++ toolchain ($PHPIZE_DEPS) and the static archive.
# ext-ladybug does not build on PHP 8.6 yet, so the PHP 8.6 image is built without ext-ladybug.
ARG LIBLBUG_VERSION=0.19.1
RUN [ "$PHP_VERSION" = 8.6 ] || { apt-get update -qq && apt-get install -y -qq --no-install-recommends $PHPIZE_DEPS \
 && mkdir /tmp/liblbug \
 && curl -fsSL "https://github.com/LadybugDB/ladybug/releases/download/v${LIBLBUG_VERSION}/liblbug-static-linux-$(uname -m)-compat.tar.gz" \
    | tar xz -C /tmp/liblbug \
 && pie install crazy-goat/ladybug-ext --enable-ladybug-static --with-liblbug=/tmp/liblbug \
 && rm -rf /tmp/liblbug /var/lib/apt/lists/* \
 && php -m | grep -qx ladybug; }

# turbocov, the coverage driver, built to register as pcov: PHPUnit 11 knows only the PCOV and Xdebug drivers, and
# picks its PCOV driver by the extension name. The ini sits outside conf.d, so tests run without it: test-all.sh adds
# the directory to PHP_INI_SCAN_DIR when COVERAGE is set.
ARG TURBOCOV_VERSION=0.1.3
RUN apt-get update -qq && apt-get install -y -qq --no-install-recommends $PHPIZE_DEPS \
 && pie install "shipmonk/turbocov:${TURBOCOV_VERSION}" --enable-turbocov-impersonate-pcov --skip-enable-extension \
 && rm -rf /var/lib/apt/lists/* \
 && mkdir -p /usr/local/etc/php/coverage.d \
 && printf 'extension=turbocov\npcov.directory=/app/src\n' > /usr/local/etc/php/coverage.d/turbocov.ini \
 && PHP_INI_SCAN_DIR=/usr/local/etc/php/coverage.d php --ri pcov | grep -q 'Registered as => pcov'

RUN printf 'memory_limit=1G\napc.enable_cli=1\napc.shm_size=256M\n' > /usr/local/etc/php/conf.d/zz-app.ini

COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

WORKDIR /app

ENV PATH="/app/vendor/bin:${PATH}"
ENTRYPOINT ["entrypoint.sh"]
CMD ["sleep", "infinity"]
