#!/bin/bash
# Actualiza Ingeriar con lo que haya en main de GitHub (E-56): copia de seguridad, código, imagen
# nueva, migraciones pendientes y comprobación. Con --si no pregunta.
# Si algo falla después de la copia: docker/volver-atras.sh
#
# Todo va dentro de una función: bash la lee entera antes de empezar, y así no importa que
# «git» cambie este mismo archivo a mitad.
source "$(dirname "$0")/comun.sh"
actualizar() {
    [ "${1:-}" = --si ] && SI=1
    bloquear
    cd "$RAIZ"
    [ -f "$ESTADO/version" ] || error "lanza antes docker/preparar.sh"
    [ -z "$(git status --porcelain --untracked-files=no)" ] || error "hay cambios sin guardar en $RAIZ"
    local vieja nueva copia pendientes nombre
    vieja=$(cat "$ESTADO/version")
    git fetch -q origin main
    nueva=$(git rev-parse --short=12 origin/main)
    if [ "$vieja" = "$nueva" ]; then
        echo "Ya está al día ($vieja)."
        return
    fi
    aviso "Cambios de $vieja a $nueva"
    git log --oneline --no-merges "$vieja..$nueva" | head -40
    confirmar "¿Actualizar?" || { echo "Sin cambios."; return; }

    aviso "Copia de seguridad"
    php_en_marcha server/copias/copia.php || error "ha fallado la copia: no se ha actualizado nada"
    copia=$(dc exec -T -u www-data ingeriar sh -c 'ls copias | grep "^ingeriar-copia-" | tail -1')

    aviso "Código e imagen nuevos"
    git checkout -q main
    git merge -q --ff-only origin/main || error "main local y GitHub se han separado"
    export INGERIAR_VERSION=$nueva
    dc build --pull ingeriar || error "la imagen no se ha construido. Sigue en marcha la versión $vieja"

    printf '%s\n%s\n' "$vieja" "$copia" > "$ESTADO/anterior"
    cp "$ESTADO/migraciones" "$ESTADO/migraciones.anterior"
    pendientes=$(migraciones_pendientes)
    dc stop ingeriar tareas
    for nombre in $pendientes; do
        aviso "Migración $nombre"
        case $nombre in
            *.sql) sql < "$MIGRACIONES/$nombre" ;;
            *.php) dc run --rm -T --no-deps --entrypoint php tareas "$MIGRACIONES/$nombre" --confirmar ;;
        esac || error "ha fallado $nombre. Ingeriar está parada: lanza docker/volver-atras.sh"
        echo "$nombre" >> "$ESTADO/migraciones"
    done

    aviso "Arrancando la versión $nueva"
    dc up -d --wait || error "no arranca. Lanza docker/volver-atras.sh"
    echo "$nueva" > "$ESTADO/version"
    comprobar || error "falta algo obligatorio. Para volver: docker/volver-atras.sh"
    aviso "Actualizada a $nueva"
}
actualizar "$@"
exit
