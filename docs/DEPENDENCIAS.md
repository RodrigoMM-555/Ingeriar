# Dependencias y puesta en marcha del servidor

Qué hay que instalar y configurar para poner Ingeriar en marcha en un servidor Ubuntu limpio. Esta lista sale del código
(E-30), no de memoria:
- las extensiones de PHP y los programas externos están en `server/instalacion/Dependencias.php`, que también usa el
  instalador para avisar de lo que falta;
- las pruebas DEP-01 y DEP-02 comprueban que esa lista cubre lo que usa el código.

**Regla:** el encargo que añada una dependencia nueva la anota en `Dependencias.php` y en este documento.

## 1. Qué necesita

| Pieza | Versión o paquete de Ubuntu | Para qué | ¿Obligatoria? |
|---|---|---|---|
| PHP | 8.1 o posterior (probado con 8.5) | Toda la aplicación (usa el tipo `never`, de PHP 8.1) | Sí |
| `pdo_mysql` | `php-mysql` | Conexión con MySQL | Sí |
| `session`, `json`, `fileinfo`, `iconv`, `ctype`, `openssl`, `phar`, `zlib` | `php-common` (viene con PHP) | Sesiones, API, tipo real de los archivos subidos, circulares en PDF, cifrado y zip de las copias | Sí |
| `zip` | `php-zip` | Descargar las circulares de una sección en un ZIP (E-22). Sin ella, esa descarga responde 501 | No |
| `curl` | `php-curl` | Solo las pruebas automáticas (`pruebas.php`) | No |
| PHP de terminal | `php-cli` | Cron de copias, restauración, migraciones en PHP y pruebas | Sí |
| MySQL | 8.0 o posterior (probado con 8.4); paquete `mysql-server` | Base de datos (`utf8mb4`, InnoDB; `demo.sql` usa `WITH RECURSIVE`) | Sí |
| `mysqldump` y `mysql` | `mysql-client` | Hacer y restaurar copias de seguridad | No, pero sin ellos no hay copias |
| `pdftoppm` | `poppler-utils` | Vista previa de los PDF entregados | No |
| Apache | `apache2` con `libapache2-mod-php` | Servidor web | Sí |
| `mod_env` | Viene con Apache (`a2enmod env`) | Solo si las credenciales van en `SetEnv` en lugar de `credenciales.php` | No |

No hacen falta `mbstring`, `gd` ni `intl`: el código no los usa (los textos con varios idiomas, los PDF y las imágenes
se tratan en PHP puro).

## 2. Instalación paso a paso (Ubuntu Server)

### 2.1 Paquetes

```bash
sudo apt update
sudo apt install apache2 libapache2-mod-php php-cli php-mysql php-zip mysql-server mysql-client poppler-utils
# Opcional, para pasar las pruebas automáticas en el servidor:
sudo apt install php-curl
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

Apache (`www-data`) escribe en `storage/` y sus subcarpetas, en `copias/` (el cron) y en `server/data/config.php`
(al guardar la Configuración):

```bash
cd /var/www/ingeriar
sudo chown -R root:www-data .
sudo chmod -R g+rwX storage copias
sudo chmod g+w server/data/config.php
```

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
(`server/data/migraciones/`, en el orden de `noteas.md` §17). Después, repetir la comprobación del paso 2.7.
