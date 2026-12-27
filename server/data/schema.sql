CREATE DATABASE IF NOT EXISTS ingeriar
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE ingeriar;

-- E-18: color (calendario), horario propuesto al crear un evento y plazo de respuesta de
-- las familias: se abre «apertura_dias» antes del inicio (NULL = siempre abierto) y se
-- cierra «cierre_horas» antes del inicio (NULL = hasta que termina el evento).
CREATE TABLE IF NOT EXISTS tipos_evento (
    codigo VARCHAR(50) PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    color CHAR(7) NULL,
    hora_inicio TIME NULL,
    hora_fin TIME NULL,
    apertura_dias SMALLINT UNSIGNED NULL,
    cierre_horas SMALLINT UNSIGNED NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

INSERT IGNORE INTO tipos_evento
    (codigo, nombre, color, hora_inicio, hora_fin, apertura_dias, cierre_horas, activo, orden)
VALUES
    ('reunión de familias', 'Reunión de familias', '#2563eb', '18:00', '19:30', 30, 0, TRUE, 10),
    ('sabado', 'Sábado', '#7c3aed', '10:30', '13:30', 14, 12, TRUE, 20),
    ('festival', 'Festival', '#db2777', '17:00', '20:00', 30, 24, TRUE, 30),
    ('excursion', 'Excursión', '#059669', '09:00', '18:00', 21, 48, TRUE, 40),
    ('acampada', 'Acampada', '#d97706', '18:00', NULL, 30, 72, TRUE, 50),
    ('otro', 'Otro', '#64748b', NULL, NULL, 30, 24, TRUE, 60);

CREATE TABLE IF NOT EXISTS secciones (
    codigo VARCHAR(50) PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    color CHAR(7) NULL,
    edad_minima TINYINT UNSIGNED NULL,
    edad_maxima TINYINT UNSIGNED NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

INSERT IGNORE INTO secciones
    (codigo, nombre, color, edad_minima, edad_maxima, activo, orden)
VALUES
    ('colonia', 'Colonia', '#ef6c00', 5, 6, TRUE, 10),
    ('manada', 'Manada', '#f2b705', 7, 9, TRUE, 20),
    ('tropa', 'Tropa', '#1e63c6', 10, 12, TRUE, 30),
    ('posta', 'Posta', '#d32f2f', 13, 15, TRUE, 40),
    ('rutas', 'Rutas', '#2e7d32', 16, 19, TRUE, 50);

CREATE TABLE IF NOT EXISTS categorias_factura (
    codigo VARCHAR(50) PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

INSERT IGNORE INTO categorias_factura (codigo, nombre, activo, orden) VALUES
    ('envíos', 'Envíos', TRUE, 10),
    ('comida', 'Comida', TRUE, 20),
    ('material', 'Material', TRUE, 30),
    ('gasolina', 'Gasolina', TRUE, 40),
    ('otros', 'Otros', TRUE, 50),
    ('agua', 'Agua', TRUE, 60),
    ('luz', 'Luz', TRUE, 70),
    ('gas', 'Gas', TRUE, 80);

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    apellidos VARCHAR(150) NOT NULL,
    email VARCHAR(254) NOT NULL UNIQUE,
    telefono VARCHAR(20) NOT NULL UNIQUE,
    -- E-24: datos personales opcionales (los usa la circular prerrellenada de E-28).
    DNI CHAR(9) NULL UNIQUE,
    direccion VARCHAR(200) NULL,
    codigo_postal CHAR(5) NULL,
    municipio VARCHAR(100) NULL,
    provincia VARCHAR(100) NULL,
    -- Hash de password_hash() (bcrypt, 60 caracteres). VARCHAR(255) deja margen
    -- para algoritmos futuros. Nunca se guarda la contraseña en claro.
    `contraseña` VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- E-29: comisiones del grupo (secretaría, tesorería…). Agrupan cargos adicionales y pueden
-- dar permisos a todos sus cargos (comisiones_permisos). No se borran, solo se desactivan.
CREATE TABLE IF NOT EXISTS comisiones (
    codigo VARCHAR(50) PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- Roles y permisos (E-13). El cargo de cada usuario está en usuarios_roles.
-- E-29: un cargo adicional pertenece como mucho a una comisión; los básicos, a ninguna.
CREATE TABLE IF NOT EXISTS roles (
    codigo VARCHAR(50) PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    basico BOOLEAN NOT NULL DEFAULT FALSE,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    comision VARCHAR(50) NULL,
    FOREIGN KEY (comision) REFERENCES comisiones(codigo)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS permisos (
    codigo VARCHAR(60) PRIMARY KEY,
    descripcion VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- E-29: permisos que da una comisión a todos sus cargos (como roles_permisos).
CREATE TABLE IF NOT EXISTS comisiones_permisos (
    codigo_comision VARCHAR(50) NOT NULL,
    codigo_permiso VARCHAR(60) NOT NULL,
    PRIMARY KEY (codigo_comision, codigo_permiso),
    FOREIGN KEY (codigo_comision) REFERENCES comisiones(codigo)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (codigo_permiso) REFERENCES permisos(codigo)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usuarios_roles (
    id_usuario INT UNSIGNED NOT NULL,
    codigo_rol VARCHAR(50) NOT NULL,
    PRIMARY KEY (id_usuario, codigo_rol),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (codigo_rol) REFERENCES roles(codigo)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS roles_permisos (
    codigo_rol VARCHAR(50) NOT NULL,
    codigo_permiso VARCHAR(60) NOT NULL,
    PRIMARY KEY (codigo_rol, codigo_permiso),
    FOREIGN KEY (codigo_rol) REFERENCES roles(codigo)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (codigo_permiso) REFERENCES permisos(codigo)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
-- Cargos básicos (basico = TRUE): todo usuario tiene exactamente uno.
-- Cargos adicionales (basico = FALSE): se suman al básico y solo añaden permisos nuevos.

-- E-29: comisiones del grupo. Agrupan cargos adicionales y pueden dar permisos a todos ellos.
INSERT IGNORE INTO comisiones (codigo, nombre, activo, orden) VALUES
    ('secretaria', 'Secretaría', TRUE, 10),
    ('tesoreria', 'Tesorería', TRUE, 20),
    ('animacion_pedagogica', 'Animación pedagógica', TRUE, 30),
    ('intendencia', 'Intendencia', TRUE, 40);

INSERT IGNORE INTO roles (codigo, nombre, basico, activo, orden, comision) VALUES
    ('administrador', 'Administrador', TRUE, TRUE, 10, NULL),
    ('scouter', 'Monitor', TRUE, TRUE, 20, NULL),
    ('tutor', 'Tutor', TRUE, TRUE, 30, NULL),
    -- E-42: familias del comité del grupo. Mismos permisos que un tutor; a diferencia del tutor,
    -- puede sumar cargos adicionales (por ejemplo, los de tesorería).
    ('comite', 'Comité', TRUE, TRUE, 35, NULL),
    -- E-29: cargos adicionales de cada comisión. No dan permisos propios: los de tesorería
    -- los da la comisión (comisiones_permisos) a todos sus cargos.
    ('lista_espera', 'Lista de espera', FALSE, TRUE, 100, 'secretaria'),
    ('actas', 'Actas', FALSE, TRUE, 110, 'secretaria'),
    ('rri', 'RRI', FALSE, TRUE, 120, 'secretaria'),
    ('documentacion_cudu', 'Documentación y CUDU', FALSE, TRUE, 130, 'secretaria'),
    ('comunicacion_drive', 'Comunicación y Drive', FALSE, TRUE, 140, 'secretaria'),
    ('correos', 'Correos', FALSE, TRUE, 150, 'secretaria'),
    ('dinero_banco', 'Dinero en el banco', FALSE, TRUE, 200, 'tesoreria'),
    ('cuotas', 'Cuotas', FALSE, TRUE, 210, 'tesoreria'),
    ('dinero_efectivo', 'Dinero en efectivo', FALSE, TRUE, 220, 'tesoreria'),
    ('subvenciones', 'Subvenciones', FALSE, TRUE, 230, 'tesoreria'),
    ('merchandising', 'Merchandising', FALSE, TRUE, 240, 'tesoreria'),
    ('creequip', 'Creequip', FALSE, TRUE, 300, 'animacion_pedagogica'),
    ('entorno_seguro', 'Entorno Seguro', FALSE, TRUE, 310, 'animacion_pedagogica'),
    ('actividades_pedagogicas', 'Actividades pedagógicas', FALSE, TRUE, 320, 'animacion_pedagogica'),
    ('participacion_infantil', 'Participación infantil', FALSE, TRUE, 330, 'animacion_pedagogica'),
    ('formacion_interna', 'Formación interna', FALSE, TRUE, 340, 'animacion_pedagogica'),
    ('accion_social', 'Acción social', FALSE, TRUE, 350, 'animacion_pedagogica'),
    ('biblioteca', 'Biblioteca', FALSE, TRUE, 360, 'animacion_pedagogica'),
    ('material_compras', 'Gestión de material y compras', FALSE, TRUE, 400, 'intendencia'),
    ('guias_verdes', 'Guías verdes', FALSE, TRUE, 410, 'intendencia');

INSERT IGNORE INTO permisos (codigo, descripcion) VALUES
    ('usuarios.ver', 'Ver a las familias y al comité, y elegir responsables'),
    ('usuarios.gestionar', 'Crear, editar y borrar usuarios y asignar cargos'),
    ('educandos.ver_propios', 'Ver solo los educandos vinculados'),
    ('educandos.ver_todos', 'Ver todos los educandos'),
    ('educandos.gestionar', 'Crear y editar educandos, incluida la baja'),
    ('eventos.ver', 'Ver el calendario de eventos'),
    ('eventos.gestionar', 'Crear, editar y borrar eventos'),
    ('asistencia.responder_propios', 'Responder asistencias y subir entregas de sus educandos'),
    ('asistencia.ver_todas', 'Ver las asistencias de todos los educandos'),
    ('asistencia.gestionar', 'Editar directamente la tabla de asistencias'),
    ('asistencia.corregir', 'Corregir la asistencia de un educando y adjuntar su circular en nombre de la familia'),
    ('documentos.ver_todos', 'Ver la documentación entregada de cualquier educando'),
    ('galeria.ver', 'Ver la galería de fotos'),
    ('galeria.subir', 'Subir y borrar fotos de la galería'),
    ('facturas.subir_propias', 'Subir y gestionar sus propias facturas'),
    ('facturas.ver_todas', 'Ver las facturas de todos'),
    ('facturas.cambiar_estado', 'Cambiar el estado de cualquier factura'),
    ('facturas.gestionar_todas', 'Editar y borrar las facturas de todos'),
    ('configuracion.gestionar', 'Cambiar la configuración del grupo y los catálogos'),
    ('roles.gestionar', 'Crear cargos y editar sus permisos'),
    ('copia.descargar', 'Descargar copias de seguridad'),
    ('conservacion.gestionar', 'Borrar para siempre a educandos dados de baja y los datos vencidos'),
    ('registro.ver', 'Consultar el registro de accesos'),
    ('documentos.subir_propios', 'Entregar la documentación de inscripción de sus educandos'),
    ('documentos.revisar', 'Revisar la documentación de inscripción, las circulares y las autorizaciones de ausencia'),
    ('inventario.gestionar', 'Gestionar el inventario de material y las listas de material'),
    -- E-54: los tutores no exportan.
    ('informes.exportar', 'Exportar e imprimir los listados de las pantallas'),
    -- E-62: reuniones. El tutor no tiene ninguno.
    ('reuniones.participar', 'Ver las reuniones, poner puntos, responder y votar'),
    ('reuniones.ver_pedagogicos', 'Ver y escribir los puntos pedagógicos de las reuniones'),
    ('reuniones.gestionar', 'Crear reuniones, editar sus apartados y ser encargado'),
    ('reuniones.revisar_actas', 'Revisar y archivar las actas de las reuniones'),
    ('reuniones.borrar', 'Borrar reuniones pasadas con sus puntos, sus tareas y sus actas');

-- El administrador tiene todos los permisos salvo los de tutor («sus» educandos), que
-- describen una relación y no una capacidad: con ellos vería el panel de tutor.
INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso)
SELECT 'administrador', codigo FROM permisos
WHERE codigo NOT IN ('educandos.ver_propios', 'asistencia.responder_propios', 'documentos.subir_propios');

INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso) VALUES
    ('scouter', 'usuarios.ver'),
    ('scouter', 'educandos.ver_todos'),
    ('scouter', 'educandos.gestionar'),
    ('scouter', 'eventos.ver'),
    ('scouter', 'eventos.gestionar'),
    ('scouter', 'asistencia.ver_todas'),
    ('scouter', 'asistencia.corregir'),
    ('scouter', 'documentos.ver_todos'),
    ('scouter', 'galeria.ver'),
    ('scouter', 'galeria.subir'),
    ('scouter', 'facturas.subir_propias'),
    ('scouter', 'documentos.revisar'),
    ('scouter', 'inventario.gestionar'),
    ('scouter', 'informes.exportar'),
    ('tutor', 'educandos.ver_propios'),
    ('tutor', 'eventos.ver'),
    ('tutor', 'asistencia.responder_propios'),
    ('tutor', 'galeria.ver'),
    ('tutor', 'documentos.subir_propios'),
    ('comite', 'educandos.ver_propios'),
    ('comite', 'eventos.ver'),
    ('comite', 'asistencia.responder_propios'),
    ('comite', 'galeria.ver'),
    ('comite', 'documentos.subir_propios'),
    ('comite', 'informes.exportar'),
    ('scouter', 'reuniones.participar'),
    ('scouter', 'reuniones.ver_pedagogicos'),
    ('scouter', 'reuniones.gestionar'),
    ('comite', 'reuniones.participar'),
    ('actas', 'reuniones.revisar_actas');

-- E-29: la comisión Tesorería ve, edita y cambia el estado de todas las facturas (E-32).
-- Lo tiene cualquiera con un cargo de la comisión. Las demás comisiones no dan permisos.
INSERT IGNORE INTO comisiones_permisos (codigo_comision, codigo_permiso) VALUES
    ('tesoreria', 'facturas.ver_todas'),
    ('tesoreria', 'facturas.cambiar_estado'),
    ('tesoreria', 'facturas.gestionar_todas');

CREATE TABLE IF NOT EXISTS educandos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    apellidos VARCHAR(150) NOT NULL,
    DNI CHAR(9) NOT NULL UNIQUE,
    -- E-24: obligatoria; con ella se calculan la edad y la sección.
    naz DATE NOT NULL,
    -- Fecha en la que deja el grupo (NULL = activo). Sus datos se borran
    -- cuando pasa el plazo de conservación de la configuración.
    fecha_baja DATE NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS facturas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- E-32: NULL si el usuario se ha borrado; su nombre queda en responsable_nombre.
    responsable_id INT UNSIGNED NULL,
    responsable_nombre VARCHAR(255) NULL,
    numero_fact INT NOT NULL,
    CIF_prov VARCHAR(20) NOT NULL,
    fecha_emision DATETIME NOT NULL,
    fecha_compra DATETIME NOT NULL,
    concepto TEXT NOT NULL,
    precio DECIMAL(10, 2) NOT NULL,
    categoria VARCHAR(50) NOT NULL,
    -- E-05: pendiente → revisada → pagada. Solo facturas.cambiar_estado lo cambia.
    estado ENUM('pendiente', 'revisada', 'pagada') NOT NULL
        DEFAULT 'pendiente',
    imagen_factura VARCHAR(255) NULL,
    estado_cambiado_por INT UNSIGNED NULL,
    estado_cambiado_en DATETIME NULL,
    CONSTRAINT fk_facturas_responsable
        FOREIGN KEY (responsable_id) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_facturas_estado_cambiado_por
        FOREIGN KEY (estado_cambiado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usuarios_educandos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT UNSIGNED NOT NULL,
    id_educando INT UNSIGNED NOT NULL,
    -- E-24: relación con el educando (opcional), para la casilla de la circular (E-28).
    relacion ENUM('madre', 'padre', 'tutor_legal') NULL,
    UNIQUE KEY unique_usuario_educando (id_usuario, id_educando),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_educando) REFERENCES educandos(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS eventos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    fecha_inicio DATETIME NOT NULL,
    fecha_fin DATETIME NOT NULL,
    id_responsable INT UNSIGNED,
    lugar VARCHAR(150),
    municipio VARCHAR(100),
    provincia VARCHAR(100),
    comunidad VARCHAR(100),
    tipo VARCHAR(50) NOT NULL,
    circular BOOLEAN NOT NULL DEFAULT FALSE,
    -- E-18: plazo de respuesta propio del evento (NULL = el de su tipo).
    apertura_dias SMALLINT UNSIGNED NULL,
    cierre_horas SMALLINT UNSIGNED NULL,
    FOREIGN KEY (id_responsable) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS eventos_secciones (
    id_evento INT UNSIGNED NOT NULL,
    seccion VARCHAR(50) NOT NULL,
    PRIMARY KEY (id_evento, seccion),
    FOREIGN KEY (id_evento) REFERENCES eventos(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS educandos_asistencias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_educando INT UNSIGNED NOT NULL,
    id_evento INT UNSIGNED NOT NULL,
    estado ENUM('pendiente', 'si', 'no') NOT NULL DEFAULT 'pendiente',
    archivo_entrega VARCHAR(255),
    -- E-22: revisión de la circular entregada (como documentos_educando). Al volver a
    -- subirla, vuelve a «pendiente».
    estado_circular ENUM('pendiente', 'revisado', 'corregir') NOT NULL DEFAULT 'pendiente',
    observaciones_circular VARCHAR(255) NULL,
    circular_revisada_por INT UNSIGNED NULL,
    circular_revisada_en DATETIME NULL,
    UNIQUE KEY unique_educando_asistencia (id_educando, id_evento),
    FOREIGN KEY (id_educando) REFERENCES educandos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_evento) REFERENCES eventos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (circular_revisada_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Galería de fotografías (E-03; reorganizada en E-41). Cada foto es de una ronda
-- (año en que empieza: 2026 = ronda 2026-2027) y está en uno de estos sitios:
--   - un evento concreto: tipo_evento e id_evento (la ronda y el tipo son los del evento);
--   - un tipo de evento sin evento concreto: tipo_evento, sin id_evento;
--   - la carpeta «Drive» de la ronda: sin tipo ni evento; id_carpeta (NULL = su raíz).
-- El servidor (api/galeria.php) comprueba que encaja en uno de los tres. El archivo se
-- guarda en storage/galeria/ con un nombre aleatorio. Al borrar un evento, sus fotos se
-- conservan como «sin evento concreto» de su tipo y su ronda.
CREATE TABLE IF NOT EXISTS galeria_carpetas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ronda SMALLINT UNSIGNED NOT NULL,
    id_padre INT UNSIGNED NULL,
    nombre VARCHAR(100) NOT NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_galeria_carpetas_ronda (ronda),
    -- Una carpeta con subcarpetas o fotos no se puede borrar (se vacía antes).
    CONSTRAINT fk_galeria_carpeta_padre FOREIGN KEY (id_padre) REFERENCES galeria_carpetas(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS galeria_fotos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ronda SMALLINT UNSIGNED NOT NULL,
    tipo_evento VARCHAR(50) NULL,
    id_evento INT UNSIGNED NULL,
    id_carpeta INT UNSIGNED NULL,
    archivo VARCHAR(255) NOT NULL UNIQUE,
    nombre_original VARCHAR(255) NOT NULL,
    id_usuario INT UNSIGNED NULL,
    fecha_subida DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_galeria_fotos_ronda (ronda, tipo_evento),
    CONSTRAINT fk_galeria_evento FOREIGN KEY (id_evento) REFERENCES eventos(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_galeria_carpeta FOREIGN KEY (id_carpeta) REFERENCES galeria_carpetas(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-41 (parte 2): álbum de fotos con contraseña. Una sola fila (id = 1): si está abierto, la
-- contraseña (password_hash; NULL = sin poner) y «version», que sube al cambiarla o al cerrar el
-- álbum y deja fuera a las visitas que entraron antes (server/auth/album.php).
CREATE TABLE IF NOT EXISTS galeria_album (
    id TINYINT UNSIGNED PRIMARY KEY,
    activo BOOLEAN NOT NULL DEFAULT FALSE,
    contrasena_hash VARCHAR(255) NULL,
    version INT UNSIGNED NOT NULL DEFAULT 0,
    cambiada_en DATETIME NULL,
    cambiada_por INT UNSIGNED NULL,
    FOREIGN KEY (cambiada_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-41 (parte 2): contraseñas del álbum mal escritas, por IP, para el límite de intentos
-- (5 en 15 minutos). Se borran al día siguiente o al acertar.
CREATE TABLE IF NOT EXISTS galeria_album_intentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_album_intentos (ip, fecha)
) ENGINE=InnoDB;

-- E-94: intentos fallidos de acceso, para el límite (10 en 15 minutos por cuenta e IP). «cuenta» es un
-- resumen (SHA-256): nunca el correo escrito. Se borran al día siguiente, al acertar o al cambiar la contraseña.
CREATE TABLE IF NOT EXISTS login_intentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cuenta CHAR(64) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_intentos (cuenta, ip, fecha)
) ENGINE=InnoDB;

-- Registro de accesos a documentación sensible (E-06). Solo se inserta desde PHP.
CREATE TABLE IF NOT EXISTS registro_accesos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_usuario INT UNSIGNED NULL,
    usuario_email VARCHAR(254) NOT NULL,
    accion VARCHAR(30) NOT NULL,
    recurso VARCHAR(30) NOT NULL,
    id_educando INT UNSIGNED NULL,
    detalle VARCHAR(255) NULL,
    ip VARCHAR(45) NULL,
    INDEX indice_registro_fecha (fecha),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_educando) REFERENCES educandos(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Documentación de inscripción (E-14).
CREATE TABLE IF NOT EXISTS documentos_base (
    codigo VARCHAR(50) PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    -- inscripcion: fichas permanentes que el tutor entrega una vez por educando.
    -- actividad (E-21): se entregan por evento: la circular de participación (código
    -- «participacion», la que se adjunta a los eventos) y la autorización de ausencia.
    tipo ENUM('inscripcion', 'actividad') NOT NULL DEFAULT 'inscripcion',
    archivo_plantilla VARCHAR(255) NULL,
    obligatorio BOOLEAN NOT NULL DEFAULT TRUE,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS documentos_educando (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_educando INT UNSIGNED NOT NULL,
    codigo_documento VARCHAR(50) NOT NULL,
    archivo VARCHAR(255) NOT NULL,
    subido_por INT UNSIGNED NULL,
    fecha_subida DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- pendiente: falta que un monitor lo revise; corregir: el monitor pide cambios.
    estado ENUM('pendiente', 'revisado', 'corregir') NOT NULL DEFAULT 'pendiente',
    observaciones VARCHAR(255) NULL,
    revisado_por INT UNSIGNED NULL,
    revisado_en DATETIME NULL,
    UNIQUE KEY unico_documento_educando (id_educando, codigo_documento),
    FOREIGN KEY (id_educando) REFERENCES educandos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (codigo_documento) REFERENCES documentos_base(codigo)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (subido_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (revisado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-20: permisos de cada educando. Los anota el monitor al marcar como correcto un documento
-- que los recoge (la ficha de inscripción o la circular específica de cada permiso). Vale la
-- última revisión. concedido NULL: sin datos.
CREATE TABLE IF NOT EXISTS educandos_permisos (
    id_educando INT UNSIGNED NOT NULL,
    codigo_permiso ENUM('whatsapp', 'volver_solo', 'vehiculo', 'imagen') NOT NULL,
    concedido BOOLEAN NULL,
    codigo_documento VARCHAR(50) NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_por INT UNSIGNED NULL,
    PRIMARY KEY (id_educando, codigo_permiso),
    FOREIGN KEY (id_educando) REFERENCES educandos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (codigo_documento) REFERENCES documentos_base(codigo)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (actualizado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-21: autorización para ausentarse de una actividad. Se entrega por evento y educando
-- (opcional, solo si asiste), junto a su circular de participación, y se revisa con el
-- mismo flujo que documentos_educando. Se borra con la ronda vencida (E-16).
CREATE TABLE IF NOT EXISTS ausencias_evento (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_evento INT UNSIGNED NOT NULL,
    id_educando INT UNSIGNED NOT NULL,
    archivo VARCHAR(255) NOT NULL,
    subido_por INT UNSIGNED NULL,
    fecha_subida DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado ENUM('pendiente', 'revisado', 'corregir') NOT NULL DEFAULT 'pendiente',
    observaciones VARCHAR(255) NULL,
    revisado_por INT UNSIGNED NULL,
    revisado_en DATETIME NULL,
    UNIQUE KEY unica_ausencia_evento (id_evento, id_educando),
    FOREIGN KEY (id_evento) REFERENCES eventos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_educando) REFERENCES educandos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (subido_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (revisado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;
-- E-37: política de privacidad. Cada versión publicada guarda su texto completo (JSON) y no se modifica: así se sabe qué
-- aceptó cada persona. El id es el número de versión.
CREATE TABLE IF NOT EXISTS politicas_privacidad (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    contenido TEXT NOT NULL,
    requiere_aceptacion BOOLEAN NOT NULL DEFAULT TRUE,
    fecha_publicacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    publicada_por INT UNSIGNED NULL,
    FOREIGN KEY (publicada_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS politicas_aceptaciones (
    id_usuario INT UNSIGNED NOT NULL,
    id_politica INT UNSIGNED NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario, id_politica),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_politica) REFERENCES politicas_privacidad(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-52: contraseña provisional (la puso el administrador) y fecha del último cambio, que
-- cierra las sesiones anteriores. Aparte de usuarios para que no salga en su formulario ni en
-- las exportaciones. Sin fila = contraseña definitiva.
CREATE TABLE IF NOT EXISTS usuarios_contrasena (
    id_usuario INT UNSIGNED PRIMARY KEY,
    provisional BOOLEAN NOT NULL DEFAULT FALSE,
    cambiada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-19: qué avisos quiere recibir cada usuario (sin fila = activado). tipo es uno de
-- Avisos::PERMISOS (server/dominio/Avisos.php).
CREATE TABLE IF NOT EXISTS usuarios_avisos (
    id_usuario INT UNSIGNED NOT NULL,
    tipo VARCHAR(40) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id_usuario, tipo),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-36 (parte 2): idioma elegido por cada usuario (sin fila o NULL = el del grupo). Aparte
-- de usuarios para que no salga en su formulario ni en las exportaciones.
CREATE TABLE IF NOT EXISTS usuarios_preferencias (
    id_usuario INT UNSIGNED PRIMARY KEY,
    idioma VARCHAR(10) NULL,
    -- E-82: NULL = el del grupo.
    tema ENUM('claro', 'oscuro', 'dispositivo') NULL,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-53: avisos push. Suscripción de cada dispositivo de un usuario y avisos ya enviados.
-- Suscripción de cada dispositivo (navegador) de un usuario. La crea el navegador con
-- PushManager.subscribe() al activar las notificaciones en «Mis preferencias». endpoint es la
-- dirección del servicio de push (Google, Mozilla, Apple…); p256dh y auth, las claves con las que
-- se cifra cada aviso para ese dispositivo. huella (SHA-256 del endpoint) evita duplicados:
-- el endpoint es demasiado largo para un índice único.
CREATE TABLE IF NOT EXISTS suscripciones_push (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT UNSIGNED NOT NULL,
    endpoint VARCHAR(1000) NOT NULL,
    huella CHAR(64) NOT NULL,
    p256dh VARCHAR(255) NOT NULL,
    auth VARCHAR(255) NOT NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unica_huella_push (huella),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Avisos ya enviados por push a cada usuario (id estable de Avisos.php), para no repetirlos.
-- El envío borra los de más de 90 días.
CREATE TABLE IF NOT EXISTS avisos_enviados (
    id_usuario INT UNSIGNED NOT NULL,
    id_aviso VARCHAR(150) NOT NULL,
    enviado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario, id_aviso),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO documentos_base
    (codigo, nombre, tipo, archivo_plantilla, obligatorio, activo, orden)
VALUES
    ('participacion', 'Autorización de participación en actividades', 'actividad', NULL, FALSE, TRUE, 0),
    ('ficha_inscripcion', 'Ficha de inscripción en el grupo (menor de edad)', 'inscripcion', NULL, TRUE, TRUE, 10),
    ('ficha_sanitaria_menor', 'Ficha sanitaria (menor de edad)', 'inscripcion', NULL, TRUE, TRUE, 20),
    ('ficha_sanitaria_mayor', 'Ficha sanitaria (mayor de edad)', 'inscripcion', NULL, FALSE, TRUE, 30),
    ('exclusion_responsabilidad', 'Exclusión de responsabilidad', 'inscripcion', NULL, TRUE, TRUE, 40),
    ('autorizacion_ausencia', 'Autorización para ausentarse de actividades', 'actividad', NULL, FALSE, TRUE, 50),
    ('autorizacion_imagen_menor', 'Autorización de uso de imagen (menor de edad)', 'inscripcion', NULL, TRUE, TRUE, 60),
    ('autorizacion_imagen_mayor', 'Autorización de uso de imagen (mayor de edad)', 'inscripcion', NULL, FALSE, TRUE, 70),
    ('autorizacion_whatsapp', 'Autorización para grupos de WhatsApp', 'inscripcion', NULL, TRUE, TRUE, 80),
    ('autorizacion_vehiculo', 'Autorización de viaje en vehículo privado', 'inscripcion', NULL, TRUE, TRUE, 90),
    ('autorizacion_volver_solo', 'Autorización para volver solo a casa', 'inscripcion', NULL, TRUE, TRUE, 100);

-- E-63: reuniones. Solo se leen y escriben desde server/reuniones/ (api/reuniones.php).
-- Se guarda también el nombre de las personas, para conservarlo si se borra su cuenta.
CREATE TABLE IF NOT EXISTS reuniones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fecha DATETIME NOT NULL,
    lugar VARCHAR(150) NULL,
    estado ENUM('abierta', 'en_curso', 'por_revisar', 'archivada') NOT NULL DEFAULT 'abierta',
    creada_por INT UNSIGNED NULL,
    creada_por_nombre VARCHAR(255) NOT NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- E-65: el encargado es uno solo porque es una columna. Las versiones suben con cada cambio:
    -- las pantallas preguntan por ellas. La común no sube con los cambios de puntos pedagógicos.
    iniciada_en DATETIME NULL,
    terminada_en DATETIME NULL,
    id_encargado INT UNSIGNED NULL,
    encargado_nombre VARCHAR(255) NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    version_comun INT UNSIGNED NOT NULL DEFAULT 1,
    -- E-68: su ronda venció: se borró todo lo suyo menos las actas archivadas.
    contenido_borrado BOOLEAN NOT NULL DEFAULT FALSE,
    INDEX idx_reuniones_estado (estado, fecha),
    FOREIGN KEY (creada_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_encargado) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-63: apartados en los que se agrupan los puntos. id_reunion NULL = predeterminado (sale en
-- todas las reuniones, menos en las que se quite); si no, es solo de esa reunión.
CREATE TABLE IF NOT EXISTS reuniones_apartados (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    comision VARCHAR(50) NULL,
    id_reunion INT UNSIGNED NULL,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (comision) REFERENCES comisiones(codigo)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-75: apartados que salen siempre, quitados de una reunión concreta.
CREATE TABLE IF NOT EXISTS reuniones_apartados_quitados (
    id_reunion INT UNSIGNED NOT NULL,
    id_apartado INT UNSIGNED NOT NULL,
    PRIMARY KEY (id_reunion, id_apartado),
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_apartado) REFERENCES reuniones_apartados(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-63: puntos. Sin ninguna fila en reuniones_pasos, el punto está en espera. Los pedagógicos
-- solo los ve quien tiene reuniones.ver_pedagogicos.
CREATE TABLE IF NOT EXISTS reuniones_puntos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- 500: en el punto en el que se revisa una tarea, es el texto de la tarea.
    titulo VARCHAR(500) NOT NULL,
    explicacion TEXT NULL,
    id_apartado INT UNSIGNED NULL,
    pedagogico BOOLEAN NOT NULL DEFAULT FALSE,
    id_autor INT UNSIGNED NULL,
    autor_nombre VARCHAR(255) NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- E-65: sube al editarlo, para no pisar el cambio de otra persona.
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (id_apartado) REFERENCES reuniones_apartados(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_autor) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-63: paso de un punto por una reunión. El nombre y el orden del apartado se copian aquí
-- cuando se cambia un apartado que usa una reunión ya terminada, para no alterarla.
CREATE TABLE IF NOT EXISTS reuniones_pasos (
    id_punto INT UNSIGNED NOT NULL,
    id_reunion INT UNSIGNED NOT NULL,
    apartado_nombre VARCHAR(100) NULL,
    apartado_orden SMALLINT UNSIGNED NULL,
    -- E-65: movido = salió de esta reunión hacia otra o a la espera. inicio_* es el punto al
    -- empezar la reunión (NULL = improvisado) y final_*, al moverlo.
    tachado BOOLEAN NOT NULL DEFAULT FALSE,
    movido BOOLEAN NOT NULL DEFAULT FALSE,
    acta TEXT NULL,
    acta_revision INT UNSIGNED NOT NULL DEFAULT 0,
    conclusion TEXT NULL,
    conclusion_revision INT UNSIGNED NOT NULL DEFAULT 0,
    inicio_titulo VARCHAR(500) NULL,
    inicio_explicacion TEXT NULL,
    inicio_apartado VARCHAR(100) NULL,
    final_titulo VARCHAR(500) NULL,
    final_explicacion TEXT NULL,
    PRIMARY KEY (id_punto, id_reunion),
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-64: respuesta de cada persona a un punto, antes de la reunión (una por persona). Va con el
-- punto aunque cambie de reunión. Un usuario borrado deja su respuesta con su nombre.
CREATE TABLE IF NOT EXISTS reuniones_respuestas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_punto INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NULL,
    usuario_nombre VARCHAR(255) NOT NULL,
    texto TEXT NOT NULL,
    UNIQUE KEY unica_respuesta (id_punto, id_usuario),
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-64: quién ha avisado de si irá a una reunión. Sin fila, no ha dicho nada.
CREATE TABLE IF NOT EXISTS reuniones_asistencia (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_reunion INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NULL,
    usuario_nombre VARCHAR(255) NOT NULL,
    ira BOOLEAN NULL,
    -- E-65: papel elegido al entrar en la reunión en curso y si cuenta como asistente.
    papel ENUM('acta', 'participante', 'mirando') NULL,
    asistio BOOLEAN NOT NULL DEFAULT FALSE,
    UNIQUE KEY unica_asistencia (id_reunion, id_usuario),
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-65: las respuestas de cada punto tal como estaban al empezar la reunión: son las que salen
-- en ella y en su acta, aunque el punto se mueva a otra y allí se cambien.
CREATE TABLE IF NOT EXISTS reuniones_respuestas_inicio (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_punto INT UNSIGNED NOT NULL,
    id_reunion INT UNSIGNED NOT NULL,
    usuario_nombre VARCHAR(255) NOT NULL,
    texto TEXT NOT NULL,
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-66: tareas que salen de un punto. id_base es la última reunión en la que se ha hablado de ella (en
-- la que se creó o la última en la que se revisó): se revisa en la siguiente, en fecha_limite o
-- después (NULL = en la próxima). cerrada = ya no se vuelve a revisar.
CREATE TABLE IF NOT EXISTS reuniones_tareas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_punto INT UNSIGNED NOT NULL,
    id_origen INT UNSIGNED NULL,
    id_base INT UNSIGNED NULL,
    texto VARCHAR(500) NOT NULL,
    fecha_limite DATE NULL,
    estado ENUM('pendiente', 'hecha', 'no_hace_falta') NOT NULL DEFAULT 'pendiente',
    cerrada BOOLEAN NOT NULL DEFAULT FALSE,
    -- Quien la marcó como hecha antes de revisarla.
    hecha_por_nombre VARCHAR(255) NULL,
    -- E-80: la tarea de la que sale, si se puso al revisarla.
    id_anterior INT UNSIGNED NULL,
    -- E-81: el punto en el que se revisa. Pasa por las reuniones como los demás.
    id_punto_revision INT UNSIGNED NULL,
    UNIQUE KEY unico_punto_revision (id_punto_revision),
    FOREIGN KEY (id_punto_revision) REFERENCES reuniones_puntos(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_anterior) REFERENCES reuniones_tareas(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_origen) REFERENCES reuniones(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_base) REFERENCES reuniones(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-66: para quién es: una fila por persona o por cargo. La de un cargo es de quien lo tenga en cada
-- momento. El nombre se conserva si se borran.
CREATE TABLE IF NOT EXISTS reuniones_tareas_para (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_tarea INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NULL,
    codigo_rol VARCHAR(50) NULL,
    nombre VARCHAR(255) NOT NULL,
    FOREIGN KEY (id_tarea) REFERENCES reuniones_tareas(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (codigo_rol) REFERENCES roles(codigo)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-66: qué se dijo de una tarea en cada reunión en la que se revisó. Sale en su acta.
CREATE TABLE IF NOT EXISTS reuniones_tareas_revisiones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_tarea INT UNSIGNED NOT NULL,
    id_reunion INT UNSIGNED NOT NULL,
    resultado ENUM('pendiente', 'hecha', 'no_hace_falta') NOT NULL,
    nota TEXT NULL,
    fecha_limite DATE NULL,
    UNIQUE KEY unica_revision (id_tarea, id_reunion),
    FOREIGN KEY (id_tarea) REFERENCES reuniones_tareas(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-67: actas archivadas. Cada corrección es una versión nueva y las anteriores se conservan. De cada
-- una hay dos PDF en storage/reuniones/: el completo y el del comité, sin lo pedagógico.
CREATE TABLE IF NOT EXISTS reuniones_actas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_reunion INT UNSIGNED NOT NULL,
    numero SMALLINT UNSIGNED NOT NULL,
    archivada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    archivada_por_nombre VARCHAR(255) NOT NULL,
    archivo_monitores VARCHAR(255) NOT NULL,
    archivo_comite VARCHAR(255) NOT NULL,
    -- E-77: lo mismo que dice cada PDF, en JSON, para verlo en la aplicación (NULL = archivada antes).
    contenido_monitores MEDIUMTEXT NULL,
    contenido_comite MEDIUMTEXT NULL,
    UNIQUE KEY unica_version (id_reunion, numero),
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-69: archivos y enlaces de un punto; van con él aunque cambie de reunión. Tiene archivo (en
-- storage/reuniones/) o enlace, nunca los dos.
CREATE TABLE IF NOT EXISTS reuniones_adjuntos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_punto INT UNSIGNED NOT NULL,
    nombre VARCHAR(200) NOT NULL,
    archivo VARCHAR(255) NULL,
    enlace VARCHAR(1000) NULL,
    autor_nombre VARCHAR(255) NOT NULL,
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-69: encuestas de un punto en una reunión.
CREATE TABLE IF NOT EXISTS reuniones_encuestas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_punto INT UNSIGNED NOT NULL,
    id_reunion INT UNSIGNED NOT NULL,
    pregunta VARCHAR(300) NOT NULL,
    varias BOOLEAN NOT NULL DEFAULT FALSE,
    anonima BOOLEAN NOT NULL DEFAULT FALSE,
    cerrada BOOLEAN NOT NULL DEFAULT FALSE,
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- votos: solo en las anónimas, cuántos lleva la opción. En las demás se cuentan en reuniones_encuestas_votos.
CREATE TABLE IF NOT EXISTS reuniones_encuestas_opciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_encuesta INT UNSIGNED NOT NULL,
    texto VARCHAR(150) NOT NULL,
    votos INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (id_encuesta) REFERENCES reuniones_encuestas(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Quién ha votado ya, sin decir qué: es lo único que se guarda de una persona en una anónima.
CREATE TABLE IF NOT EXISTS reuniones_encuestas_votantes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_encuesta INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NULL,
    UNIQUE KEY unico_votante (id_encuesta, id_usuario),
    FOREIGN KEY (id_encuesta) REFERENCES reuniones_encuestas(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Qué ha votado cada persona. En las anónimas no se escribe nunca.
CREATE TABLE IF NOT EXISTS reuniones_encuestas_votos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_opcion INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NULL,
    usuario_nombre VARCHAR(255) NOT NULL,
    UNIQUE KEY unico_voto (id_opcion, id_usuario),
    FOREIGN KEY (id_opcion) REFERENCES reuniones_encuestas_opciones(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-63: apartados predeterminados de las reuniones, solo si no hay ninguno. La comisión se
-- enlaza si existe.
INSERT INTO reuniones_apartados (nombre, comision, orden)
SELECT d.nombre, c.codigo, d.orden
FROM (
    SELECT 'Secretaría' AS nombre, 'secretaria' AS comision, 10 AS orden
    UNION ALL SELECT 'Tesorería', 'tesoreria', 20
    UNION ALL SELECT 'Animación pedagógica', 'animacion_pedagogica', 30
    UNION ALL SELECT 'Intendencia', 'intendencia', 40
    UNION ALL SELECT 'Campamentos', NULL, 50
    UNION ALL SELECT 'Secciones', NULL, 60
    UNION ALL SELECT 'Otros', NULL, 70
) d
LEFT JOIN comisiones c ON c.codigo = d.comision
WHERE NOT EXISTS (SELECT 1 FROM reuniones_apartados)
ORDER BY d.orden;
