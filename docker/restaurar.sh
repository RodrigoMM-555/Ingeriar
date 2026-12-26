#!/bin/bash
# Restaura una copia de seguridad (E-56), también en un servidor recién preparado:
#   docker/restaurar.sh <copia.zip.cifrado> [--sobrescribir]
# --sobrescribir vacía antes la base de datos. claves.env tiene que tener la
# INGERIAR_COPIAS_CLAVE con la que se hizo la copia.
source "$(dirname "$0")/comun.sh"
[ $# -ge 1 ] || error "uso: docker/restaurar.sh <copia> [--sobrescribir]"
[ "${INGERIAR_BLOQUEADO:-}" = 1 ] || bloquear
copia=$1
nombre=$(basename "$copia")
[[ $nombre =~ ^ingeriar-copia-[0-9-]+\.zip(\.cifrado)?$ ]] || error "nombre de copia no válido: $nombre"
sobrescribir=()
if [ "${2:-}" = --sobrescribir ]; then
    sobrescribir=(--sobrescribir)
    confirmar "Se borran los datos actuales y se ponen los de $nombre. ¿Continuar?" || exit 1
fi
dc up -d --wait mysql
dc stop ingeriar tareas
# Se deja la copia dentro de copias/, donde la ve el contenedor. La carpeta es de www-data.
if [ "$(dirname "$(realpath -m "$copia")")" != "$(realpath -m "$INGERIAR_DATOS/copias")" ]; then
    dc run --rm -T --no-deps --entrypoint sh tareas -c "umask 077; cat > 'copias/$nombre'" < "$copia"
fi
# Se descifra y se comprueba antes de borrar nada: con la clave equivocada, se para aquí.
dc run --rm -T --no-deps --entrypoint php tareas -r '
    require "server/copias/comun-copias.php";
    $copia = "copias/" . $argv[1];
    if (str_ends_with($copia, ".cifrado")) {
        descifrarFichero($copia, "/tmp/prueba.zip", variableEntorno("INGERIAR_COPIAS_CLAVE"));
        $copia = "/tmp/prueba.zip";
    }
    isset((new PharData($copia))["base-de-datos.sql"]) || exit(1);
' "$nombre" || error "la copia no se puede abrir. No se ha cambiado nada: arranca de nuevo con docker/orden.sh up -d"
if [ ${#sobrescribir[@]} -gt 0 ]; then
    # Se vacía la base para que no queden tablas de una versión posterior.
    dc exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot' <<'SQL'
DROP DATABASE ingeriar;
CREATE DATABASE ingeriar CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
SQL
fi
dc run --rm -T --no-deps --entrypoint php tareas server/copias/restaurar.php "copias/$nombre" \
    --base=ingeriar --confirmar "${sobrescribir[@]}"
dc up -d --wait
