#!/bin/bash
# Pasa las copias de seguridad a un disco externo ya montado (E-56):
#   sudo docker/copiar-a-disco.sh /mnt/copias
# Las copias de Ingeriar ya van cifradas y sirve cualquier disco o pendrive. La copia del Drive
# (INGERIAR_COPIA_DRIVE, por defecto /srv/backup) no lo está: solo se copia a un disco cifrado.
source "$(dirname "$0")/comun.sh"
[ "$(id -u)" = 0 ] || error "lánzalo con sudo"
destino=${1:-}
[ -n "$destino" ] && mountpoint -q "$destino" || error "«$destino» no es un disco montado"
origen=$INGERIAR_DATOS/copias
compgen -G "$origen/ingeriar-copia-*.cifrado" >/dev/null || error "no hay copias cifradas en $origen"

aviso "Copias de Ingeriar"
mkdir -p "$destino/ingeriar"
# Las que ya no están en el servidor se conservan en el disco.
rsync -rt --info=stats1 --include='ingeriar-copia-*.cifrado' --exclude='*' "$origen/" "$destino/ingeriar/"
for copia in "$origen"/ingeriar-copia-*.cifrado; do
    cmp -s "$copia" "$destino/ingeriar/$(basename "$copia")" || error "no coincide $(basename "$copia")"
done

drive=${INGERIAR_COPIA_DRIVE:-/srv/backup}
if [ -d "$drive" ]; then
    if lsblk -no TYPE "$(findmnt -no SOURCE --target "$destino")" | grep -qx crypt; then
        aviso "Copia del Drive"
        rsync -rt --delete --info=stats1 "$drive/" "$destino/drive/"
    else
        aviso "La copia del Drive no se pasa: el disco no está cifrado y lleva datos personales"
    fi
fi
sync
aviso "Hecho. Copia más reciente: $(ls "$destino/ingeriar" | tail -1)"
echo "Desmonta el disco antes de desconectarlo: sudo umount $destino"
