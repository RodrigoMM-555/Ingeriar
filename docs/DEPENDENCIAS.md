# Dependencias y puesta en marcha del servidor

Qué hay que instalar y configurar para poner Ingeriar en marcha en un servidor Ubuntu limpio. Esta lista sale del código
(E-30), no de memoria:
- las extensiones de PHP y los programas externos están en `server/instalacion/Dependencias.php`, que también usa el
  instalador para avisar de lo que falta;
- las pruebas DEP-01 y DEP-02 comprueban que esa lista cubre lo que usa el código.

**Regla:** el encargo que añada una dependencia nueva la anota en `Dependencias.php` y en este documento.

**Con Docker** (el servidor del grupo, E-56) todo esto va dentro de la imagen: seguir `docs/DESPLIEGUE.md`. Una dependencia
nueva hay que añadirla también en `docker/Dockerfile`.

## 1. Qué necesita

| Pieza | Versión o paquete de Ubuntu | Para qué | ¿Obligatoria? |
|---|---|---|---|
| PHP | 8.1 o posterior (probado con 8.5); 8.2 para los avisos push | Toda la aplicación (usa el tipo `never`, de PHP 8.1) | Sí |
| `pdo_mysql` | `php-mysql` | Conexión con MySQL | Sí |
| `session`, `json`, `fileinfo`, `iconv`, `ctype`, `openssl`, `phar`, `zlib` | `php-common` (viene con PHP) | Sesiones, API, tipo real de los archivos subidos, circulares en PDF, cifrado y zip de las copias | Sí |
| `zip` | `php-zip` | Descargar las circulares de una sección en un ZIP (E-22). Sin ella, esa descarga responde 501 | No |
| `curl` | `php-curl` | Las pruebas automáticas (`pruebas.php`) y los avisos push (E-53) | No |
| `mbstring` | `php-mbstring` | Avisos push: la librería `minishlink/web-push` la necesita | No |
| `gmp` | `php-gmp` | Avisos push: acelera el cifrado de cada aviso | No |
| Composer | `composer` | Instalar las librerías de los avisos push (E-53) y de las actas en PDF (E-67), en `vendor/` | No, pero sin ellas no hay avisos push ni se pueden archivar actas |
| PHP de terminal | `php-cli` | Cron de copias, restauración, migraciones en PHP y pruebas | Sí |
| MySQL | 8.0 o posterior (probado con 8.4); paquete `mysql-server` | Base de datos (`utf8mb4`, InnoDB; `demo.sql` usa `WITH RECURSIVE`) | Sí |
| `mysqldump` y `mysql` | `mysql-client` | Hacer y restaurar copias de seguridad | No, pero sin ellos no hay copias |
| `pdftoppm` | `poppler-utils` | Vista previa de los PDF entregados | No |
| Python | 3.10 o posterior (`python3`; probado con 3.14) | Reuniones en directo (E-72): `server/directo/servidor.py` | No, sin él las reuniones se actualizan cada 3 segundos |
| `websockets` | 13 o posterior (`python3-websockets`; probada con 15.0.1 y 17.4) | WebSockets de las reuniones en directo | No, como Python |
| Apache | `apache2` con `libapache2-mod-php` | Servidor web | Sí |
| `mod_env` | Viene con Apache (`a2enmod env`) | Solo si las credenciales van en `SetEnv` en lugar de `credenciales.php` | No |

No hacen falta `gd` ni `intl`: el código no los usa (los textos con varios idiomas, los PDF y las imágenes se tratan en
PHP puro o con FPDF). `mbstring` solo la necesita la librería de los avisos push; el código propio usa `iconv`.

Las actas de las reuniones (E-67) se crean con la librería `setasign/fpdf`, instalada con Composer (`composer install`; decisión del
usuario, 2026-12-27). Sin ella no se pueden archivar, y se avisa al intentarlo; el resto funciona igual. Pide `gd` solo para algunas
imágenes, que no se usan: `composer.json` la da por presente.

Los avisos push (E-53) usan otra librería de fuera, `minishlink/web-push`, instalada también con Composer
(decisión del usuario, 2026-12-22). Sin ella, sin las extensiones o sin las claves VAPID la aplicación funciona igual y
los avisos solo llegan con la aplicación abierta, como en E-19. El instalador y `comprobar-servidor.php` lo avisan.

## 2. Instalación paso a paso (Ubuntu Server)

### 2.1 Paquetes

```bash
sudo apt update
sudo apt install apache2 libapache2-mod-php php-cli php-mysql php-zip mysql-server mysql-client poppler-utils
# Opcional: actas en PDF (E-67, solo composer), avisos push con la aplicación cerrada (E-53) y pruebas automáticas en el servidor:
sudo apt install php-curl php-mbstring php-gmp composer
```

### 2.2 Base de datos y usuario de la aplicación

La aplicación nunca se conecta como `root`. Se crea un usuario con permisos solo sobre su base. Pon una contraseña
nueva: la de desarrollo está en el historial público de git.

```bash
sudo mysql
```

```sql
CREATE DATABASE ingeriar CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ingeriar_app'@'localhost' IDENTIFIED BY 'una-contraseña-larga-y-nueva';
GRANT ALL PRIVILEGES ON ingeriar.* TO 'ingeriar_app'@'localhost';
```

### 2.3 Código

```bash
sudo git clone https://github.com/<usuario>/Ingeriar.git /var/www/ingeriar
```

Para los avisos push y las actas en PDF, instalar las librerías con las versiones exactas de `composer.lock`. Crea `vendor/` en la raíz del
proyecto, fuera de `public/`, así que no se sirve por la web:

```bash
cd /var/www/ingeriar
sudo composer install --no-dev --optimize-autoloader
```

### 2.4 Credenciales

Copia la plantilla, pon la contraseña del paso 2.2 y, si se quieren copias cifradas, una clave para las copias:

```bash
cd /var/www/ingeriar/server/data
sudo cp credenciales.ejemplo.php credenciales.php
sudo nano credenciales.php        # INGERIAR_DB_PASSWORD y, mejor, INGERIAR_COPIAS_CLAVE
sudo chown root:www-data credenciales.php
sudo chmod 640 credenciales.php   # solo lo lee Apache (y root)
```

`credenciales.php` está en `.gitignore` y nunca se sube al repositorio.

Hay otra forma: definir las mismas variables con `SetEnv` en el VirtualHost. Si están en los dos sitios, manda la
variable. Pero el cron de las copias no ve las variables de Apache, y habría que repetirlas en la línea del cron. Por
eso se recomienda el fichero.

| Variable | Obligatoria | Por defecto |
|---|---|---|
| `INGERIAR_DB_PASSWORD` | Sí | (ninguno: sin ella la aplicación no conecta y lo dice) |
| `INGERIAR_DB_HOST`, `INGERIAR_DB_PORT`, `INGERIAR_DB_NAME`, `INGERIAR_DB_USER` | No | `localhost`, `3306`, `ingeriar`, `ingeriar_app` |
| `INGERIAR_COPIAS_CLAVE` | Muy recomendable | Sin ella las copias, que llevan datos de menores, no se cifran |
| `INGERIAR_COPIAS_DESTINO`, `INGERIAR_COPIAS_RETENER` | No | `copias/` del proyecto, `10` |
| `INGERIAR_TOKEN_INSTALACION` | No | Si existe, el instalador pide escribirlo |
| `INGERIAR_VAPID_PUBLICA`, `INGERIAR_VAPID_PRIVADA`, `INGERIAR_VAPID_CONTACTO` | No | Sin ellas no hay avisos push (paso 2.10) |
| `INGERIAR_DIRECTO_CLAVE`, `INGERIAR_DIRECTO_AVISOS`, `INGERIAR_DIRECTO_URL` | No | Sin la clave no hay reuniones en directo (paso 2.11) |

### 2.5 Apache

Publicar solo `public/`: así `server/`, `storage/` y `copias/` quedan fuera de la web aunque falle un `.htaccess`. Por
ejemplo, en `/etc/apache2/sites-available/ingeriar.conf`:

```apache
<VirtualHost *:80>
    ServerName ingeriar.example.test
    DocumentRoot /var/www/ingeriar/public
    <Directory /var/www/ingeriar/public>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog ${APACHE_LOG_DIR}/ingeriar-error.log
    CustomLog ${APACHE_LOG_DIR}/ingeriar-access.log combined
</VirtualHost>
```

```bash
sudo a2ensite ingeriar && sudo a2dissite 000-default
sudo apache2ctl configtest && sudo systemctl reload apache2
```

`AllowOverride All` hace falta para que Apache lea `public/.htaccess`: sin listados de carpetas y sin servir `.sql`,
`.env`, `.log`… Si por comodidad se publica la carpeta entera, como en la instalación local
`http://localhost/Ingeriar/public`, tiene que estar en esa carpeta. Si no, se pueden abrir `server/`, `storage/` y
`copias/` desde el navegador.

Con datos reales hace falta HTTPS (por ejemplo, con `certbot --apache`): con HTTPS la cookie de sesión lleva `Secure`, y la
aplicación instalable (E-19) solo funciona con HTTPS (o en `localhost`): sin él no hay *service worker*, ni modo sin conexión,
ni notificaciones. Ver `docs/PWA.md`.

**PHP (`php.ini` de Apache)**: `upload_max_filesize`, `post_max_size` y `max_file_uploads` tienen que dar para subir
varias fotos a la vez. La aplicación limita además el tamaño con «Tamaño máximo de archivos» de Configuración.

### 2.6 Permisos de las carpetas

Apache (`www-data`) escribe en `storage/` y sus subcarpetas y en `copias/` (el cron). Desde E-55 la configuración del
grupo se guarda en `storage/configuracion/config.json`: `server/data/config.php` son los valores de fábrica, la
aplicación no lo modifica y no necesita permiso de escritura.

```bash
cd /var/www/ingeriar
sudo chown -R root:www-data .
sudo chmod -R g+rwX storage copias
```

`storage/` es lo único, junto con la base de datos y `copias/`, que hay que conservar al actualizar o al sustituir el
código (en un contenedor, un volumen). Ahí están los archivos subidos, el inventario y la configuración del grupo.

### 2.7 Comprobar el servidor

```bash
cd /var/www/ingeriar
sudo -u www-data php server/herramientas/comprobar-servidor.php
```

Recorre todo lo anterior y marca cada línea con OK, FALTA (obligatorio) o AVISO (opcional):
- PHP y sus extensiones;
- los programas externos, buscados en el PATH de `www-data`;
- los permisos de escritura;
- la contraseña y la conexión con MySQL, que no sea `root` y la versión;
- la clave de las copias.

Devuelve 0 si no falta nada obligatorio. Después de instalar una extensión hay que reiniciar Apache
(`sudo systemctl restart apache2`).

### 2.8 Instalar la aplicación

Abrir `https://<servidor>/instalador.html`. El instalador también avisa de las dependencias que falten:
- si falta algo obligatorio, no deja instalar;
- si falta algo opcional, lo dice y deja seguir.

El instalador crea las tablas, los datos iniciales y el primer administrador. Pasos siguientes: `noteas.md` §17.

### 2.9 Copias de seguridad

Programarlas con cron **como el usuario de Apache**, que es el que puede leer `storage/`:

```bash
sudo crontab -u www-data -e
0 3 * * * php /var/www/ingeriar/server/copias/copia.php
```

La contraseña de MySQL y `INGERIAR_COPIAS_CLAVE` se toman de `credenciales.php`. La carpeta de copias hay que copiarla
además fuera del servidor, cifrada y con la clave guardada aparte (`noteas.md` §18).

### 2.10 Avisos push (opcional, E-53)

Necesitan HTTPS, la librería del paso 2.3 y unas claves VAPID propias de la instalación. Las claves se generan **una sola
vez**: si se cambian, todas las suscripciones dejan de valer y cada usuario tiene que volver a activar las notificaciones.

```bash
cd /var/www/ingeriar
php server/herramientas/generar-claves-vapid.php   # escribe las tres líneas
sudo nano server/data/credenciales.php               # pegarlas y poner el correo del grupo en INGERIAR_VAPID_CONTACTO
```

La clave privada no se sube nunca al repositorio. El correo de contacto lo usa el servicio de push (Google, Mozilla,
Apple) si tiene que avisar de un problema.

El envío lo hace un cron cada 15 minutos, también como el usuario de Apache:

```bash
sudo crontab -u www-data -e
*/15 * * * * php /var/www/ingeriar/server/push/enviar-avisos.php
```

Calcula los avisos de cada usuario suscrito y manda solo los que no se le hayan mandado antes. Si una vuelta no ha
terminado cuando empieza la siguiente, la segunda no hace nada. Para probarlo con un usuario concreto:

```bash
sudo -u www-data php /var/www/ingeriar/server/push/enviar-avisos.php --probar=<correo del usuario>
```

### 2.11 Reuniones en directo (opcional, E-72)

Es otro programa en marcha, con la misma clave que PHP. No está en `Dependencias.php` porque PHP no lo usa directamente.
Para probarlo en el equipo de desarrollo:

```bash
sudo apt install python3 python3-websockets
# En credenciales.php: INGERIAR_DIRECTO_CLAVE, INGERIAR_DIRECTO_AVISOS=127.0.0.1:8766 e INGERIAR_DIRECTO_URL=ws://localhost:8765
INGERIAR_DIRECTO_CLAVE=<la misma> INGERIAR_DIRECTO_PHP=http://localhost/Ingeriar/public \
  INGERIAR_DIRECTO_HOST=127.0.0.1 python3 server/directo/servidor.py
```

Con HTTPS, el servidor web tiene que mandar `/directo` al puerto 8765, y entonces `INGERIAR_DIRECTO_URL` sobra. El puerto
8766 es interno: no se abre nunca hacia fuera.

## 3. Lista de comprobación del primer arranque

| # | Comprobación | Orden | Resultado esperado |
|---|---|---|---|
| 1 | Versión de PHP | `php -v` | 8.1 o posterior |
| 2 | Extensiones | `php -m` | Aparecen `pdo_mysql`, `fileinfo`, `iconv`, `ctype`, `openssl`, `Phar`, `zlib` y, si se instaló, `zip` |
| 3 | Programas externos | `which pdftoppm mysqldump mysql` | Tres rutas |
| 4 | MySQL | `mysql --version` | 8.0 o posterior |
| 5 | Todo junto, como Apache | `sudo -u www-data php server/herramientas/comprobar-servidor.php` | «No falta nada obligatorio.» |
| 6 | Solo se publica `public/` | `curl -I https://<servidor>/server/data/config.php` | 404 (con DocumentRoot en `public/`) o 403 |
| 7 | Sin listados de carpetas | `curl -I https://<servidor>/nucleo/` | 403 |
| 8 | El instalador | Abrir `instalador.html` | «Instalación nueva.» y ningún aviso de dependencias |
| 9 | Una copia de prueba | `sudo -u www-data php server/copias/copia.php` | Un `.zip.cifrado` nuevo en `copias/` |
| 10 | Pruebas automáticas | Ver abajo | Todas superadas |
| 11 | Avisos push (si se usan) | `sudo -u www-data php server/push/enviar-avisos.php` | Una línea con «usuarios 0, avisos nuevos 0…», sin errores |

**Pruebas automáticas.** Se pasan solo contra una base de pruebas y nunca contra la de producción, porque crean y borran
datos. Cómo prepararla: `docs/PLAN-PRUEBAS.md`.

```bash
php server/pruebas/pruebas-credenciales.php      # credenciales y dependencias; sin base de datos
INGERIAR_DB_NAME=<base de pruebas> php server/pruebas/pruebas.php <url de pruebas> --confirmar
php server/pruebas/pruebas-copias.php --base-vacia=<base vacía> --confirmar
INGERIAR_DB_NAME=<base vacía> php server/pruebas/pruebas-instalador.php <url> --confirmar
```

## 4. Instalaciones que ya existen

Al actualizar el código de una instalación que ya funciona hay que aplicar las migraciones nuevas
(`server/data/migraciones/`, en el orden de `noteas.md` §17). Si `composer.lock` ha cambiado, ejecutar también
`composer install --no-dev --optimize-autoloader`. Después, repetir la comprobación del paso 2.7.

### 4.1 Actualizar una instalación anterior a E-55 (configuración del grupo)

Antes de E-55, lo que se guardaba en Configuración se escribía en `server/data/config.php`. Desde E-55 se guarda en
`storage/configuracion/config.json`, y `config.php` son los valores de fábrica. Si no se pasa, la aplicación mostraría
los valores de fábrica (nada se borra: el `config.php` antiguo sigue ahí hasta que se sustituya).

1. Si el código se actualiza con `git pull`, git no deja pisar el `config.php` modificado: guárdalo antes fuera del
   código, por ejemplo `cp server/data/config.php /root/config-antiguo.php`, y deja el de fábrica con
   `git checkout server/data/config.php`. Si el código se copia sin tocar `config.php` (rsync con `--exclude`), no hace
   falta.
2. Actualiza el código.
3. Pasa la configuración a `storage/`, como el usuario de Apache:

   ```bash
   sudo -u www-data php server/herramientas/migrar-configuracion.php                       # si config.php sigue siendo el antiguo
   sudo -u www-data php server/herramientas/migrar-configuracion.php --desde=/root/config-antiguo.php
   ```

   Se puede repetir: si ya hay una configuración guardada en `storage/` no la toca (con `--sobrescribir` sí).
4. Comprueba en la aplicación el nombre, los colores y el logo. Después deja `config.php` de fábrica
   (`git checkout server/data/config.php`) y quita el permiso de escritura que tenía:
   `sudo chmod g-w server/data/config.php`.
