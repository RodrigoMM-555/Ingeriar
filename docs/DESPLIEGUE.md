# Poner Ingeriar en marcha con Docker y Cloudflare Tunnel

Guía del servidor del grupo (E-56). Para instalar sin Docker, `docs/DEPENDENCIAS.md`.

## 1. Cómo está montado

| Contenedor | Qué hace |
|---|---|
| `ingeriar` | Apache con PHP 8.5 y el código. Solo se abre desde el propio servidor (`127.0.0.1:8080`) |
| `mysql` | MySQL 8.4, sin puertos y en una red sin internet |
| `tareas` | Copia de seguridad diaria (a partir de las 3:00) y avisos push cada 15 minutos |
| `directo` | Reuniones en directo (E-72): WebSockets en Python. Sin puertos abiertos y sin acceso a la base ni a los archivos |
| `cloudflared` | Túnel de Cloudflare: la única entrada desde internet. No se abre ningún puerto en el router |

En el servidor, todo está en una carpeta. El código se puede borrar y volver a bajar; **lo demás, no**:

```
~/ingeriar/
├── codigo/       este repositorio
├── claves.env    contraseñas y claves
├── datos/        mysql/, storage/ (archivos y configuración) y copias/
└── estado/       versión en marcha y migraciones aplicadas
```

El usuario necesita estar en el grupo `docker`, que en la práctica equivale a ser administrador del servidor.

## 2. Primer arranque

```bash
sudo apt install docker.io docker-compose-v2 docker-buildx
sudo usermod -aG docker $USER        # y volver a entrar
mkdir -p ~/ingeriar && cd ~/ingeriar
git clone https://github.com/RodrigoMM-555/Ingeriar.git codigo
codigo/docker/preparar.sh            # la primera vez tarda varios minutos
```

1. **Guardar `claves.env` fuera del servidor.** Sin `INGERIAR_COPIAS_CLAVE` las copias no se pueden abrir.
2. En `claves.env`, poner `INGERIAR_VAPID_CONTACTO=mailto:<correo del grupo>` y lanzar `codigo/docker/orden.sh up -d`.
3. **Pasar el instalador** antes de abrir nada a internet. El puerto solo escucha en el servidor, así que hay que llegar a él
   por SSH. Desde el portátil:
   ```bash
   ssh -L 8080:127.0.0.1:8080 admin_seeonee@seeoneecomputer
   ```
   Con esa ventana abierta, entrar en `http://localhost:8080/instalador.html`, escribir el token
   (`INGERIAR_TOKEN_INSTALACION` de `claves.env`) y crear el administrador.
4. Comprobar que no sale ningún FALTA ni AVISO:
   ```bash
   codigo/docker/orden.sh exec -u www-data ingeriar php server/herramientas/comprobar-servidor.php
   ```

## 3. Cloudflare

1. Tener el dominio en la cuenta de Cloudflare (comprado allí o con sus servidores de nombres).
2. En Zero Trust, dentro de Networks, crear un túnel de tipo Cloudflared. De la orden que enseña solo hace falta el
   **token** (el texto largo del final): va en `TUNNEL_TOKEN` de `claves.env`.
3. En ese túnel, añadir un nombre público: `ingeriar.<dominio>`, servicio `HTTP`, dirección `ingeriar:80`.
   Para las reuniones en directo (E-72), otro nombre público con el mismo subdominio y dominio, ruta `^/directo$`,
   servicio `HTTP`, dirección `directo:8765`. Tiene que quedar **encima** del anterior: se usa el primero que coincide.
   La ruta es una expresión regular; con `directo` a secas se desviarían también otros archivos de la aplicación.
4. En el dominio, SSL/TLS: activar «Always Use HTTPS».
5. Conectar: `codigo/docker/tunel.sh`. No deja hacerlo si aún no hay ningún usuario. Para cortar el acceso desde internet:
   `codigo/docker/tunel.sh parar`.

Antes de meter datos reales, la política de privacidad tiene que nombrar a Cloudflare: el tráfico pasa descifrado por sus
servidores.

## 4. Actualizar

```bash
~/ingeriar/codigo/docker/actualizar.sh
```

Enseña los cambios que hay en `main` y pregunta. Después hace una copia, baja el código, construye la imagen, aplica las
migraciones pendientes en orden, arranca y comprueba. La aplicación solo se para desde las migraciones hasta el arranque.

Si algo sale mal: `~/ingeriar/codigo/docker/volver-atras.sh`. Vuelve a la versión anterior y, si hubo migraciones, restaura
la copia que se hizo justo antes; en ese caso se pierde lo guardado después. Solo deshace la última actualización.

Las imágenes antiguas ocupan sitio. Para borrar las que no son ni la actual ni la anterior: `docker image ls ingeriar` y
`docker image rm ingeriar:<versión>`.

**Al pasar a E-72**, una sola vez y después de actualizar: `docker/directo.sh` (crea la clave de las reuniones en directo y
arranca el servicio) y la ruta de Cloudflare del apartado 3.

## 5. Copias de seguridad

- **Cada noche**, en `datos/copias/`, cifradas. Se conservan las 14 últimas (`INGERIAR_COPIAS_RETENER`).
- **Una copia ahora:** `docker/orden.sh exec -u www-data ingeriar php server/copias/copia.php`
- **En un disco externo**, para que no se pierda todo si falla el servidor:
  ```bash
  lsblk                                  # buscar el disco, p. ej. sdb1
  sudo mkdir -p /mnt/copias && sudo mount /dev/sdb1 /mnt/copias
  sudo ~/ingeriar/codigo/docker/copiar-a-disco.sh /mnt/copias
  sudo umount /mnt/copias                # antes de desconectarlo
  ```
  Las copias de Ingeriar ya van cifradas y sirve cualquier disco o pendrive. La copia del Drive del grupo (`/srv/backup`) no
  va cifrada: el script solo la pasa si el disco lo está (LUKS). Un disco siempre conectado no protege de un robo o de una
  subida de tensión: desconectarlo después de copiar.

## 6. Restaurar

```bash
docker/restaurar.sh /ruta/ingeriar-copia-AAAA-MM-DD-HHMMSS.zip.cifrado --sobrescribir
```

**En un servidor nuevo:** seguir el apartado 2 hasta `preparar.sh`; en vez de pasar el instalador, poner en el `claves.env`
nuevo la `INGERIAR_COPIAS_CLAVE` antigua (y las `INGERIAR_VAPID_*`, para no perder las suscripciones a los avisos) y
restaurar. Conviene que el código sea de la misma versión que la copia.

## 7. Si algo falla

| Qué mirar | Orden |
|---|---|
| Qué está en marcha | `docker/orden.sh ps` |
| Mensajes de la aplicación | `docker/orden.sh logs --tail 100 ingeriar` |
| Copias y avisos | `docker/orden.sh logs --tail 100 tareas` y `datos/copias/registro-copias.log` |
| Reuniones en directo | `docker/orden.sh logs --tail 50 directo`. Si no funciona, las reuniones se actualizan cada 3 segundos |
| Túnel | `docker/orden.sh --profile tunel logs --tail 50 cloudflared` |
| Reiniciar | `docker/orden.sh restart ingeriar` |

`docker/orden.sh` es `docker compose` con las claves y la versión puestas: no usar `docker compose` directamente.
