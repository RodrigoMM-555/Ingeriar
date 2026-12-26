#!/bin/bash
# Deshace la última actualización (E-56): vuelve a la imagen anterior. Si hubo migraciones,
# restaura también la copia hecha justo antes, y se pierde lo guardado desde entonces.
source "$(dirname "$0")/comun.sh"
volver() {
    [ "${1:-}" = --si ] && SI=1
    bloquear
    cd "$RAIZ"
    [ -f "$ESTADO/anterior" ] || error "no hay ninguna actualización que deshacer"
    local version copia
    { read -r version; read -r copia; } < "$ESTADO/anterior"
    docker image inspect "ingeriar:$version" >/dev/null 2>&1 || error "ya no está la imagen ingeriar:$version"
    # Con una migración a medias la lista no cambia, así que se mira también si arrancó.
    local con_datos=0
    cmp -s "$ESTADO/migraciones" "$ESTADO/migraciones.anterior" || con_datos=1
    [ "$(cat "$ESTADO/version")" = "$version" ] && con_datos=1
    if [ $con_datos = 1 ]; then
        echo "Se vuelve a $version y se restaura $copia."
        echo "Se pierde lo que se haya guardado después de esa copia."
    else
        echo "Se vuelve a $version. Los datos no cambian."
    fi
    confirmar "¿Continuar?" || return
    git checkout -q --detach "$version"
    export INGERIAR_VERSION=$version
    if [ $con_datos = 1 ]; then
        INGERIAR_BLOQUEADO=1 SI=1 "$RAIZ/docker/restaurar.sh" "$INGERIAR_DATOS/copias/$copia" --sobrescribir
        cp "$ESTADO/migraciones.anterior" "$ESTADO/migraciones"
    fi
    dc up -d --wait
    echo "$version" > "$ESTADO/version"
    rm "$ESTADO/anterior"
    comprobar
    aviso "En marcha la versión $version"
}
volver "$@"
exit
