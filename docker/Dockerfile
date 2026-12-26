# Imagen de Ingeriar (E-56): Apache con PHP. Ubuntu 26.04 trae la versión de PHP con la que se
# prueba la aplicación (8.5) y el cliente oficial de MySQL 8.4; la imagen oficial de PHP usa
# Debian, cuyo mysqldump es el de MariaDB.
FROM ubuntu:26.04 AS base
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        apache2 libapache2-mod-php php-cli php-mysql php-zip php-curl php-mbstring php-gmp \
        mysql-client poppler-utils ca-certificates curl tzdata \
    && rm -rf /var/lib/apt/lists/*

# Librería de los avisos push (E-53), con las versiones exactas de composer.lock.
FROM base AS librerias
RUN apt-get update && apt-get install -y --no-install-recommends composer unzip
WORKDIR /librerias
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress

FROM base
COPY docker/apache.conf /etc/apache2/sites-available/ingeriar.conf
COPY docker/php.ini /tmp/ingeriar.ini
RUN a2enmod -q remoteip headers \
    && a2dissite -q 000-default && a2ensite -q ingeriar \
    && for carpeta in /etc/php/*/*/conf.d; do cp /tmp/ingeriar.ini "$carpeta/99-ingeriar.ini"; done \
    && rm /tmp/ingeriar.ini \
    && install -d -o www-data -g www-data -m 700 /var/lib/ingeriar-sesiones
WORKDIR /var/www/ingeriar
# El código es de root: la aplicación no puede modificarlo. Solo escribe en storage/ y copias/.
COPY public public
COPY server server
COPY --from=librerias /librerias/vendor vendor
COPY docker/arranque.sh docker/tareas.sh /usr/local/bin/
RUN chmod 755 /usr/local/bin/arranque.sh /usr/local/bin/tareas.sh \
    && chmod -R a+rX public server vendor && mkdir -p storage copias
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --start-interval=2s \
    CMD curl -fsS -o /dev/null http://127.0.0.1/api/idiomas.php || exit 1
ENTRYPOINT ["arranque.sh"]
