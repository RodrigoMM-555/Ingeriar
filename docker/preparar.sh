#!/bin/bash
# Primer arranque (E-56): crea las carpetas y las claves, construye la imagen y arranca Ingeriar
# sin conectarla a internet. Se puede repetir: no cambia las claves ni los datos que ya haya.
source "$(dirname "$0")/comun.sh"
bloquear
umask 077
mkdir -p "$INGERIAR_DATOS"/{mysql,storage,copias} "$ESTADO"

aleatoria() { LC_ALL=C tr -dc 'A-Za-z0-9' < <(head -c 4096 /dev/urandom) | head -c "$1"; }

if [ ! -f "$CLAVES" ]; then
    [ -z "$(ls -A "$INGERIAR_DATOS/mysql" 2>/dev/null)" ] \
        || error "hay una base de datos en $INGERIAR_DATOS/mysql pero falta $CLAVES: recupéralo"
    aviso "Claves nuevas en $CLAVES"
    sed -e "s/^INGERIAR_DB_PASSWORD=.*/INGERIAR_DB_PASSWORD=$(aleatoria 32)/" \
        -e "s/^INGERIAR_DB_ROOT_PASSWORD=.*/INGERIAR_DB_ROOT_PASSWORD=$(aleatoria 32)/" \
        -e "s/^INGERIAR_COPIAS_CLAVE=.*/INGERIAR_COPIAS_CLAVE=$(aleatoria 40)/" \
        -e "s/^INGERIAR_TOKEN_INSTALACION=.*/INGERIAR_TOKEN_INSTALACION=$(aleatoria 24)/" \
        -e "s/^INGERIAR_DIRECTO_CLAVE=.*/INGERIAR_DIRECTO_CLAVE=$(aleatoria 40)/" \
        "$RAIZ/docker/claves.ejemplo.env" > "$CLAVES.nuevo"
    mv "$CLAVES.nuevo" "$CLAVES"
fi
chmod 600 "$CLAVES"

if [ -f "$ESTADO/version" ]; then
    error "Ingeriar ya está preparada. Para cambiar de versión, usa docker/actualizar.sh"
fi
INGERIAR_VERSION=$(version_del_codigo)
export INGERIAR_VERSION
aviso "Construyendo la versión $INGERIAR_VERSION"
dc build --pull ingeriar

if grep -q '^INGERIAR_VAPID_PRIVADA=$' "$CLAVES"; then
    aviso "Claves de los avisos push"
    vapid=$(docker run --rm --entrypoint php "ingeriar:$INGERIAR_VERSION" server/herramientas/generar-claves-vapid.php)
    for nombre in INGERIAR_VAPID_PUBLICA INGERIAR_VAPID_PRIVADA; do
        valor=$(grep "$nombre" <<<"$vapid" | grep -oE '[A-Za-z0-9_-]{40,}' | head -1)
        [ -n "$valor" ] || error "no se ha podido generar $nombre"
        sed -i "s/^$nombre=.*/$nombre=$valor/" "$CLAVES"
    done
fi

aviso "Arrancando (sin internet)"
dc up -d --wait
# El instalador crea la base con el esquema completo: las migraciones de esta versión ya están.
migraciones_pendientes >> "$ESTADO/migraciones"
echo "$INGERIAR_VERSION" > "$ESTADO/version"
comprobar || error "falta algo obligatorio (arriba)"
cat <<FIN

Listo. Ahora, en este orden (docs/DESPLIEGUE.md):
  1. Guarda una copia de $CLAVES fuera del servidor. Sin INGERIAR_COPIAS_CLAVE
     las copias de seguridad no se pueden abrir.
  2. Escribe en ese archivo INGERIAR_VAPID_CONTACTO=mailto:<correo del grupo> (sin él no hay avisos push)
     y lanza docker/orden.sh up -d
  3. Pasa el instalador en http://127.0.0.1:$(grep -oP '^INGERIAR_PUERTO=\K.*' "$CLAVES" || echo 8080)/instalador.html
     con el token INGERIAR_TOKEN_INSTALACION, y crea el administrador.
  4. Solo después, conecta el túnel con docker/tunel.sh
FIN
