#!/bin/bash
# Tareas periódicas de Ingeriar (E-56), como www-data. No usa cron porque cron no recibe las
# variables de entorno del contenedor, que es donde están las claves.
#   - Avisos push: cada 15 minutos (si hay claves VAPID y correo de contacto).
#   - Copia de seguridad: una al día a partir de INGERIAR_HORA_COPIA. Si el servidor estaba
#     apagado a esa hora, se hace al encenderlo.
set -uo pipefail
cd /var/www/ingeriar
hora_copia=$((10#${INGERIAR_HORA_COPIA:-3}))
trap 'exit 0' TERM INT

esperar() { sleep "$1" & wait $!; }

ultimo_intento=""
while true; do
    touch /tmp/tareas-viva
    hoy=$(date +%F)
    if [ $((10#$(date +%H))) -ge "$hora_copia" ] && [ "$ultimo_intento" != "$hoy" ] \
        && ! compgen -G "copias/ingeriar-copia-$hoy-*" >/dev/null; then
        # Sin tablas no hay nada que copiar (todavía no se ha pasado el instalador).
        if php server/herramientas/comprobar-servidor.php | grep -q '^  OK     Esquema instalado'; then
            ultimo_intento=$hoy
            php server/copias/copia.php || echo "ERROR: ha fallado la copia de seguridad de $hoy" >&2
        fi
    fi
    if [ -n "${INGERIAR_VAPID_PRIVADA:-}" ] && [ -n "${INGERIAR_VAPID_CONTACTO:-}" ]; then
        php server/push/enviar-avisos.php || echo "ERROR: ha fallado el envío de avisos" >&2
    fi
    esperar $((900 - $(date +%s) % 900))
done
