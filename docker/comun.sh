# Funciones comunes de los scripts de docker/ (E-56). Se carga con «source».
#
# Carpetas, junto al repositorio y fuera de él:
#   <base>/codigo       este repositorio
#   <base>/claves.env   claves (permisos 600)
#   <base>/datos        mysql/, storage/ y copias/
#   <base>/estado       versión en marcha y migraciones aplicadas
set -euo pipefail
RAIZ=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
BASE=${INGERIAR_BASE:-$(dirname "$RAIZ")}
CLAVES=$BASE/claves.env
ESTADO=$BASE/estado
export INGERIAR_DATOS=$BASE/datos
MIGRACIONES=server/data/migraciones

error() { echo "ERROR: $*" >&2; exit 1; }
aviso() { echo; echo "== $*"; }

confirmar() {
    [ "${SI:-}" = 1 ] && return 0
    local respuesta
    read -r -p "$1 (s/N) " respuesta
    [[ $respuesta =~ ^[sS]$ ]]
}

# docker compose con las claves y la versión en marcha.
dc() {
    [ -f "$CLAVES" ] || error "no existe $CLAVES. Lanza antes docker/preparar.sh"
    : "${INGERIAR_VERSION:=$(cat "$ESTADO/version" 2>/dev/null || true)}"
    export INGERIAR_VERSION
    docker compose --project-directory "$RAIZ" -f "$RAIZ/compose.yaml" --env-file "$CLAVES" "$@"
}

version_del_codigo() { git -C "$RAIZ" rev-parse --short=12 HEAD; }

# No dos operaciones a la vez.
bloquear() {
    mkdir -p "$ESTADO"
    exec 9>"$ESTADO/.bloqueo"
    flock -n 9 || error "hay otra operación en marcha"
}

# PHP como www-data en un contenedor que ya está en marcha.
php_en_marcha() { dc exec -T -u www-data ingeriar php "$@"; }

# SQL de la entrada estándar, con el usuario de la aplicación.
sql() {
    dc exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -N --default-character-set=utf8mb4 -u"$MYSQL_USER" "$MYSQL_DATABASE"'
}

# Migraciones del código que no están en la lista de aplicadas, en el orden en que se
# añadieron al repositorio (el nombre solo lleva el mes).
migraciones_pendientes() {
    git -C "$RAIZ" log --reverse --diff-filter=A --format= --name-only -- "$MIGRACIONES" \
        | sed 's#.*/##' | awk 'NF && !visto[$0]++' | while read -r nombre; do
            [ -f "$RAIZ/$MIGRACIONES/$nombre" ] || continue
            grep -qxF "$nombre" "$ESTADO/migraciones" 2>/dev/null || echo "$nombre"
        done
}

comprobar() {
    php_en_marcha server/herramientas/comprobar-servidor.php
}
