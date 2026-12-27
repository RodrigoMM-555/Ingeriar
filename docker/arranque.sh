#!/bin/bash
# Arranque del contenedor de Ingeriar (E-56): prepara las carpetas de datos y lanza Apache.
set -euo pipefail
cd /var/www/ingeriar
for carpeta in storage storage/galeria storage/facturas storage/configuracion storage/inventario \
    storage/documentos storage/documentos/biblioteca storage/reuniones copias; do
    mkdir -p "$carpeta"
done
# Solo lo que no sea ya de www-data (por ejemplo, tras copiar archivos a mano).
find storage copias ! -user www-data -exec chown -h www-data:www-data {} +
chmod 700 copias
# apache2ctl borra las variables de entorno, y ahí van las claves: se lanza apache2 directamente.
set +u
. /etc/apache2/envvars
set -u
mkdir -p "$APACHE_RUN_DIR" "$APACHE_LOCK_DIR"
rm -f "$APACHE_PID_FILE"
exec apache2 -DFOREGROUND
