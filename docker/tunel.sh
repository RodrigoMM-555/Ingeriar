#!/bin/bash
# Conecta Ingeriar a internet con el túnel de Cloudflare (E-56), o la desconecta con «parar».
source "$(dirname "$0")/comun.sh"
if [ "${1:-}" = parar ]; then
    dc --profile tunel stop cloudflared
    exit
fi
grep -qE '^TUNNEL_TOKEN=.+' "$CLAVES" || error "falta TUNNEL_TOKEN en $CLAVES"
# El instalador no puede quedar abierto: tiene que haber ya un usuario creado.
usuarios=$(echo 'SELECT COUNT(*) FROM usuarios' | sql 2>/dev/null) || usuarios=0
[ "${usuarios:-0}" -gt 0 ] || error "pasa antes el instalador y crea el administrador"
dc --profile tunel up -d --wait cloudflared
dc --profile tunel logs --tail 5 cloudflared
