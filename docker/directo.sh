#!/bin/bash
# Activa las reuniones en directo (E-72): crea su clave en claves.env si falta y arranca el
# servicio. Solo hace falta en un servidor preparado antes de E-72. Se puede repetir.
source "$(dirname "$0")/comun.sh"
bloquear
[ -f "$CLAVES" ] || error "no existe $CLAVES. Lanza antes docker/preparar.sh"
if ! grep -qE '^INGERIAR_DIRECTO_CLAVE=.+' "$CLAVES"; then
    aviso "Clave nueva en $CLAVES"
    clave=$(LC_ALL=C tr -dc 'A-Za-z0-9' < <(head -c 4096 /dev/urandom) | head -c 40)
    nuevo=$(umask 077; mktemp "$CLAVES.XXXXXX")
    { grep -v '^INGERIAR_DIRECTO_CLAVE=' "$CLAVES" || true; echo "INGERIAR_DIRECTO_CLAVE=$clave"; } > "$nuevo"
    mv "$nuevo" "$CLAVES"
fi
dc up -d --wait
dc logs --tail 3 directo
