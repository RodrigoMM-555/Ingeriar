<?php

// SQL de las reuniones (E-63), siempre con consultas preparadas.
//
// Lo pedagógico se filtra aquí y solo aquí: todo método que lea puntos, o algo que cuelgue de
// ellos, recibe $verPedagogicos (el permiso de quien pregunta) y usa filtroPedagogico().

class RepositorioReuniones
{
    // E-72: qué ha cambiado en la transacción, por reunión: ['solo_texto' => bool, 'reiniciar' =>
    // puntos que ahora ve otra gente, 'textos' => [[punto, campo], …]].
    private array $cambios = [];
    // Se llama con $cambios después de confirmar cada transacción.
    public ?Closure $alConfirmar = null;

    public function __construct(private PDO $db)
    {
    }

    // E-69: archivos de adjuntos que se han quedado sin su fila. Se borran después de confirmar.
    private array $sobrantes = [];

    public function enTransaccion(callable $operacion): mixed
    {
        $this->db->beginTransaction();
        $this->cambios = [];
        $this->sobrantes = [];
        try {
            $resultado = $operacion();
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        $this->borrarArchivosSobrantes();
        if ($this->cambios && $this->alConfirmar) {
            ($this->alConfirmar)($this->cambios);
        }
        return $resultado;
    }

    public function borrarArchivosSobrantes(): void
    {
        foreach ($this->sobrantes as $archivo) {
            borrarDeAlmacen('reuniones', $archivo);
        }
        $this->sobrantes = [];
    }

    private function apuntarCambio(int $idReunion, ?array $texto = null, ?int $reiniciar = null): void
    {
        $cambio = $this->cambios[$idReunion] ?? ['solo_texto' => true, 'reiniciar' => [], 'textos' => []];
        $cambio['solo_texto'] = $cambio['solo_texto'] && $texto !== null;
        if ($texto) {
            $cambio['textos'][] = $texto;
        }
        if ($reiniciar !== null) {
            $cambio['reiniciar'][] = $reiniciar;
        }
        $this->cambios[$idReunion] = $cambio;
    }

    private function ejecutar(string $sql, array $parametros = []): PDOStatement
    {
        $consulta = $this->db->prepare($sql);
        $consulta->execute($parametros);
        return $consulta;
    }

    // ---------- Reuniones ----------

    // $bloquear: dentro de una transacción, para que no cambie de estado mientras tanto.
    public function reunion(int $id, bool $bloquear = false): ?array
    {
        return $this->ejecutar('SELECT id, fecha, lugar, estado, id_encargado, encargado_nombre AS encargado, version, version_comun, contenido_borrado
            FROM reuniones WHERE id = ?'
            . ($bloquear ? ' FOR UPDATE' : ''), [$id])->fetch() ?: null;
    }

    // La que está en curso, si hay, y las abiertas, de la más próxima a la más lejana.
    public function reunionesActivas(): array
    {
        return $this->ejecutar("SELECT id, fecha, lugar, estado FROM reuniones
            WHERE estado IN ('abierta', 'en_curso') ORDER BY estado = 'abierta', fecha, id")->fetchAll();
    }

    public function reuniones(): array
    {
        return $this->ejecutar('SELECT id, fecha, lugar, estado FROM reuniones ORDER BY fecha, id')->fetchAll();
    }

    public function crearReunion(string $fecha, ?string $lugar, int $idUsuario, string $nombre): int
    {
        $this->ejecutar('INSERT INTO reuniones (fecha, lugar, creada_por, creada_por_nombre) VALUES (?, ?, ?, ?)',
            [$fecha, $lugar, $idUsuario, $nombre]);
        return (int) $this->db->lastInsertId();
    }

    public function editarReunion(int $id, string $fecha, ?string $lugar): void
    {
        $this->ejecutar('UPDATE reuniones SET fecha = ?, lugar = ? WHERE id = ?', [$fecha, $lugar, $id]);
    }

    // Se van con ella sus pasos (los puntos quedan en espera) y sus apartados propios.
    public function borrarReunion(int $id): void
    {
        $this->apuntarCambio($id);
        $this->ejecutar('DELETE FROM reuniones WHERE id = ?', [$id]);
    }

    // E-75: borra una reunión terminada y devuelve sus PDF, para borrarlos después de confirmar. Se van sus
    // puntos y las tareas creadas en ella. Un punto que ha pasado por otra reunión se queda en la otra.
    public function borrarTerminada(int $id): array
    {
        $archivos = $this->ejecutar('SELECT archivo_monitores, archivo_comite FROM reuniones_actas WHERE id_reunion = ?',
            [$id])->fetchAll(PDO::FETCH_NUM);
        $this->borrarPuntosDe($id);
        $this->borrarReunion($id);
        return array_merge(...$archivos);
    }

    private function borrarPuntosDe(int $id): void
    {
        $this->bloquearPuntos();
        $this->borrarTareas('t.id_origen = ?', $id);
        foreach ($this->ejecutar('SELECT id_punto FROM reuniones_pasos WHERE id_reunion = ? AND movido = 0', [$id])
            ->fetchAll(PDO::FETCH_COLUMN) as $punto) {
            $otra = $this->ejecutar('SELECT ps.id_reunion FROM reuniones_pasos ps JOIN reuniones r ON r.id = ps.id_reunion
                WHERE ps.id_punto = ? AND ps.id_reunion <> ? ORDER BY r.fecha DESC, r.id DESC LIMIT 1', [$punto, $id])->fetchColumn();
            if ($otra === false) {
                $this->borrarPunto((int) $punto);
            } else {
                // Acabó aquí: si no, sin esta reunión parecería que sigue en espera.
                $this->ejecutar('UPDATE reuniones_pasos SET movido = 0 WHERE id_punto = ? AND id_reunion = ?', [$punto, $otra]);
            }
        }
    }

    // ---------- Conservación (E-68) ----------

    // Reuniones de una ronda vencida, desde un día hasta otro (sin incluirlo). «borrar»: las que tienen su
    // acta guardada, que es lo que se conserva. «sin_acta»: cuántas no la tienen; no se tocan, porque se
    // perdería lo único que queda de ellas.
    public function vencidas(string $desde, string $hasta): array
    {
        $vencidas = ['borrar' => [], 'sin_acta' => 0];
        foreach ($this->ejecutar('SELECT r.id, r.estado, ra.archivo_monitores, ra.archivo_comite FROM reuniones r
            LEFT JOIN reuniones_actas ra ON ra.id_reunion = r.id
                AND ra.numero = (SELECT MAX(numero) FROM reuniones_actas WHERE id_reunion = r.id)
            WHERE r.contenido_borrado = 0 AND r.fecha >= ? AND r.fecha < ? ORDER BY r.fecha, r.id', [$desde, $hasta]) as $fila) {
            if ($fila['estado'] === 'archivada' && rutaEnAlmacen('reuniones', $fila['archivo_monitores']) !== null
                && rutaEnAlmacen('reuniones', $fila['archivo_comite']) !== null) {
                $vencidas['borrar'][] = (int) $fila['id'];
            } else {
                $vencidas['sin_acta']++;
            }
        }
        return $vencidas;
    }

    // Días de las reuniones que aún tienen contenido, para saber sus rondas.
    public function fechasConContenido(): array
    {
        return $this->ejecutar('SELECT DISTINCT DATE(fecha) FROM reuniones WHERE contenido_borrado = 0')->fetchAll(PDO::FETCH_COLUMN);
    }

    // Borra todo lo de una reunión archivada menos su fecha, su lugar y sus actas.
    public function borrarContenido(int $id): void
    {
        $this->borrarPuntosDe($id);
        foreach (['reuniones_pasos', 'reuniones_respuestas_inicio', 'reuniones_asistencia', 'reuniones_tareas_revisiones',
            'reuniones_encuestas', 'reuniones_apartados', 'reuniones_apartados_quitados'] as $tabla) {
            $this->ejecutar("DELETE FROM {$tabla} WHERE id_reunion = ?", [$id]);
        }
        $this->ejecutar('UPDATE reuniones SET contenido_borrado = 1, id_encargado = NULL, encargado_nombre = NULL WHERE id = ?', [$id]);
        $this->marcarCambioEnActivas();
    }

    public function registrar(array $usuario, string $accion, string $detalle): void
    {
        registrarAcceso($this->db, $usuario, $accion, 'reunion', null, $detalle);
    }

    // Todos los puntos en espera entran en la reunión. Primero se bloquean los puntos: si se crean
    // dos reuniones a la vez, la segunda ya ve lo que se ha llevado la primera.
    public function meterPuntosEnEspera(int $idReunion): void
    {
        $this->bloquearPuntos();
        $this->ejecutar('INSERT INTO reuniones_pasos (id_punto, id_reunion)
            SELECT p.id, ? FROM reuniones_puntos p
            WHERE NOT EXISTS (SELECT 1 FROM reuniones_pasos ps WHERE ps.id_punto = p.id AND ps.movido = 0)
                AND NOT EXISTS (SELECT 1 FROM reuniones_tareas t WHERE t.id_punto_revision = p.id)', [$idReunion]);
    }

    public function bloquearPuntos(): void
    {
        $this->ejecutar('SELECT id FROM reuniones_puntos FOR UPDATE')->fetchAll();
    }

    // ---------- Apartados ----------

    // Une el apartado (a) de un punto (p) en un paso (ps). Si está quitado de esa reunión, es como si no tuviera.
    private const APARTADO = 'LEFT JOIN reuniones_apartados a ON a.id = p.id_apartado AND NOT EXISTS (
        SELECT 1 FROM reuniones_apartados_quitados q WHERE q.id_apartado = p.id_apartado AND q.id_reunion = ps.id_reunion)';

    // Los predeterminados (con los quitados de esa reunión señalados) y los propios de la reunión indicada,
    // en su orden (los propios, al final).
    public function apartados(?int $idReunion): array
    {
        return array_map(fn($apartado) => ['quitado' => (bool) $apartado['quitado']] + $apartado,
            $this->ejecutar('SELECT a.id, a.nombre, a.comision, a.id_reunion AS reunion, q.id_apartado IS NOT NULL AS quitado
                FROM reuniones_apartados a
                LEFT JOIN reuniones_apartados_quitados q ON q.id_apartado = a.id AND q.id_reunion = ?
                WHERE a.id_reunion IS NULL OR a.id_reunion = ?
                ORDER BY a.id_reunion IS NOT NULL, a.orden, a.id', [$idReunion, $idReunion])->fetchAll());
    }

    public function apartado(int $id): ?array
    {
        return $this->ejecutar('SELECT id, nombre, comision, id_reunion AS reunion FROM reuniones_apartados
            WHERE id = ?', [$id])->fetch() ?: null;
    }

    public function crearApartado(string $nombre, ?string $comision, ?int $idReunion): int
    {
        $orden = (int) $this->ejecutar('SELECT COALESCE(MAX(orden), 0) + 10 FROM reuniones_apartados')->fetchColumn();
        $this->ejecutar('INSERT INTO reuniones_apartados (nombre, comision, id_reunion, orden) VALUES (?, ?, ?, ?)',
            [$nombre, $comision, $idReunion, $orden]);
        return (int) $this->db->lastInsertId();
    }

    public function editarApartado(int $id, string $nombre, ?string $comision): void
    {
        $this->ejecutar('UPDATE reuniones_apartados SET nombre = ?, comision = ? WHERE id = ?', [$nombre, $comision, $id]);
    }

    public function ordenarApartado(int $id, int $orden): void
    {
        $this->ejecutar('UPDATE reuniones_apartados SET orden = ? WHERE id = ?', [$orden, $id]);
    }

    public function borrarApartado(int $id): void
    {
        $this->ejecutar('DELETE FROM reuniones_apartados WHERE id = ?', [$id]);
    }

    // Uno de los que salen siempre, en esa reunión.
    public function quitarApartado(int $id, int $idReunion, bool $quitar): void
    {
        $this->ejecutar($quitar
            ? 'INSERT IGNORE INTO reuniones_apartados_quitados (id_apartado, id_reunion) VALUES (?, ?)'
            : 'DELETE FROM reuniones_apartados_quitados WHERE id_apartado = ? AND id_reunion = ?', [$id, $idReunion]);
    }

    // Antes de cambiar un apartado (o todos, con null): las reuniones ya terminadas se quedan con
    // el nombre y el orden que tenía.
    public function conservarApartadoEnTerminadas(?int $idApartado): void
    {
        $this->ejecutar("UPDATE reuniones_pasos ps
            JOIN reuniones r ON r.id = ps.id_reunion AND r.estado IN ('por_revisar', 'archivada')
            JOIN reuniones_puntos p ON p.id = ps.id_punto
            JOIN reuniones_apartados a ON a.id = p.id_apartado
            SET ps.apartado_nombre = a.nombre, ps.apartado_orden = a.orden
            WHERE ps.apartado_nombre IS NULL AND NOT EXISTS (SELECT 1 FROM reuniones_apartados_quitados q
                WHERE q.id_apartado = a.id AND q.id_reunion = ps.id_reunion)" . ($idApartado === null ? '' : ' AND a.id = ?'),
            $idApartado === null ? [] : [$idApartado]);
    }

    public function comisiones(): array
    {
        return $this->ejecutar('SELECT codigo, nombre FROM comisiones WHERE activo = 1 ORDER BY orden, nombre')->fetchAll();
    }

    public function existeComision(string $codigo): bool
    {
        return (bool) $this->ejecutar('SELECT 1 FROM comisiones WHERE codigo = ?', [$codigo])->fetchColumn();
    }

    // ---------- Puntos ----------

    // Condición sobre reuniones_puntos, con el alias p.
    private static function filtroPedagogico(bool $verPedagogicos): string
    {
        return $verPedagogicos ? '' : ' AND p.pedagogico = 0';
    }

    // Única consulta que lee puntos. $condicion y $paso son SQL fijo de esta clase, nunca un dato.
    // Con id_tarea, es el punto en el que se revisa esa tarea (E-81): va aparte de los demás.
    // $paso: qué paso se une. Un punto tiene como mucho uno sin mover: el sitio en el que está.
    private function consultarPuntos(string $condicion, array $parametros, bool $verPedagogicos,
        string $paso = 'ps.movido = 0'): array
    {
        return $this->ejecutar('SELECT p.id, COALESCE(ps.final_titulo, p.titulo) AS titulo,
                IF(ps.final_titulo IS NULL, p.explicacion, ps.final_explicacion) AS explicacion,
                p.pedagogico, p.id_autor, p.autor_nombre AS autor, p.revision,
                p.id_apartado AS apartado, NULLIF(COALESCE(ps.apartado_nombre, a.nombre), "") AS apartado_nombre,
                ps.id_reunion AS reunion, r.estado AS estado_reunion, r.id_encargado,
                COALESCE(ps.tachado, 0) AS tachado, COALESCE(ps.movido, 0) AS movido,
                ps.acta, ps.acta_revision, ps.conclusion, ps.conclusion_revision,
                ps.id_reunion IS NOT NULL AND r.estado <> "abierta" AND ps.inicio_titulo IS NULL AS improvisado,
                tr.id AS id_tarea
            FROM reuniones_puntos p
            LEFT JOIN reuniones_tareas tr ON tr.id_punto_revision = p.id
            LEFT JOIN reuniones_pasos ps ON ps.id_punto = p.id AND ' . $paso . '
            LEFT JOIN reuniones r ON r.id = ps.id_reunion
            ' . self::APARTADO . '
            WHERE ' . $condicion . self::filtroPedagogico($verPedagogicos) . '
            ORDER BY COALESCE(ps.apartado_orden, a.orden) IS NULL, a.id_reunion IS NOT NULL,
                COALESCE(ps.apartado_orden, a.orden), a.id, p.id', $parametros)->fetchAll();
    }

    public function puntosDeReunion(int $idReunion, bool $verPedagogicos): array
    {
        return $this->consultarPuntos('tr.id IS NULL AND ps.id_reunion = ?', [$idReunion], $verPedagogicos, 'TRUE');
    }

    // Los de las tareas que se revisan en esa reunión o, con null, los que esperan a que haya una.
    public function puntosDeTareas(?int $idReunion, bool $verPedagogicos): array
    {
        return $idReunion === null
            ? $this->consultarPuntos('tr.cerrada = 0 AND ps.id_punto IS NULL', [], $verPedagogicos)
            : $this->consultarPuntos('tr.id IS NOT NULL AND ps.id_reunion = ?', [$idReunion], $verPedagogicos, 'TRUE');
    }

    // El punto tal como pasó por esa reunión, aunque ya se haya movido.
    public function puntoEnReunion(int $id, int $idReunion, bool $verPedagogicos): ?array
    {
        return $this->consultarPuntos('p.id = ? AND ps.id_reunion = ?', [$id, $idReunion], $verPedagogicos, 'TRUE')[0] ?? null;
    }

    // Por qué reuniones ha pasado cada punto, por fecha.
    public function recorridos(array $idsPuntos, bool $verPedagogicos): array
    {
        if (!$idsPuntos) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($idsPuntos), '?'));
        return $this->ejecutar("SELECT ps.id_punto, r.id, r.fecha, r.estado, ps.movido
            FROM reuniones_pasos ps
            JOIN reuniones r ON r.id = ps.id_reunion
            JOIN reuniones_puntos p ON p.id = ps.id_punto
            WHERE ps.id_punto IN ({$marcas})" . self::filtroPedagogico($verPedagogicos) . '
            ORDER BY r.fecha, r.id', array_values($idsPuntos))->fetchAll();
    }

    public function puntosEnEspera(bool $verPedagogicos): array
    {
        return $this->consultarPuntos('tr.id IS NULL AND ps.id_punto IS NULL', [], $verPedagogicos);
    }

    // En el sitio en el que está. null si no existe o si es pedagógico y quien pregunta no puede verlo.
    public function punto(int $id, bool $verPedagogicos): ?array
    {
        return $this->consultarPuntos('p.id = ?', [$id], $verPedagogicos)[0] ?? null;
    }

    public function crearPunto(array $punto, int $idAutor, string $autor): int
    {
        $this->ejecutar('INSERT INTO reuniones_puntos (titulo, explicacion, id_apartado, pedagogico, id_autor, autor_nombre)
            VALUES (?, ?, ?, ?, ?, ?)', [$punto['titulo'], $punto['explicacion'], $punto['apartado'],
            (int) $punto['pedagogico'], $idAutor, $autor]);
        return (int) $this->db->lastInsertId();
    }

    public function editarPunto(int $id, array $punto): void
    {
        $this->ejecutar('UPDATE reuniones_puntos SET titulo = ?, explicacion = ?, id_apartado = ?, pedagogico = ?,
            revision = revision + 1 WHERE id = ?',
            [$punto['titulo'], $punto['explicacion'], $punto['apartado'], (int) $punto['pedagogico'], $id]);
    }

    public function bloquearPunto(int $id): void
    {
        $this->ejecutar('SELECT id FROM reuniones_puntos WHERE id = ? FOR UPDATE', [$id])->fetch();
    }

    // Con lo suyo, también sus tareas y los archivos adjuntos.
    public function borrarPunto(int $id): void
    {
        $this->borrarTareas('t.id_punto = ?', $id);
        array_push($this->sobrantes, ...$this->ejecutar('SELECT archivo FROM reuniones_adjuntos
            WHERE id_punto = ? AND archivo IS NOT NULL', [$id])->fetchAll(PDO::FETCH_COLUMN));
        $this->ejecutar('DELETE FROM reuniones_puntos WHERE id = ?', [$id]);
    }

    // Cambia el punto de sitio: de $antes a $despues (null = en espera).
    public function recolocarPunto(int $id, ?int $antes, ?int $despues): void
    {
        if ($antes === $despues) {
            return;
        }
        if ($antes !== null) {
            $this->ejecutar('DELETE FROM reuniones_pasos WHERE id_punto = ? AND id_reunion = ? AND movido = 0', [$id, $antes]);
        }
        if ($despues !== null) {
            // Si ya había salido de esa reunión, vuelve a ella.
            $this->ejecutar('INSERT INTO reuniones_pasos (id_punto, id_reunion) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE movido = 0, final_titulo = NULL, final_explicacion = NULL,
                    apartado_nombre = NULL, apartado_orden = NULL', [$id, $despues]);
        }
    }

    // ---------- Respuestas y asistencia (E-64) ----------

    // Respuestas de los puntos indicados, en el orden en que se escribieron.
    public function respuestas(array $idsPuntos, bool $verPedagogicos): array
    {
        if (!$idsPuntos) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($idsPuntos), '?'));
        return $this->ejecutar("SELECT re.id_punto, re.id_usuario, re.usuario_nombre AS nombre, re.texto
            FROM reuniones_respuestas re
            JOIN reuniones_puntos p ON p.id = re.id_punto
            WHERE re.id_punto IN ({$marcas})" . self::filtroPedagogico($verPedagogicos) . '
            ORDER BY re.id', array_values($idsPuntos))->fetchAll();
    }

    public function guardarRespuesta(int $idPunto, int $idUsuario, string $nombre, string $texto): void
    {
        $this->ejecutar('INSERT INTO reuniones_respuestas (id_punto, id_usuario, usuario_nombre, texto) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE usuario_nombre = VALUES(usuario_nombre), texto = VALUES(texto)',
            [$idPunto, $idUsuario, $nombre, $texto]);
    }

    public function borrarRespuesta(int $idPunto, int $idUsuario): void
    {
        $this->ejecutar('DELETE FROM reuniones_respuestas WHERE id_punto = ? AND id_usuario = ?', [$idPunto, $idUsuario]);
    }

    public function asistencia(int $idReunion): array
    {
        return $this->ejecutar('SELECT id_usuario, usuario_nombre AS nombre, ira, papel, asistio FROM reuniones_asistencia
            WHERE id_reunion = ? ORDER BY usuario_nombre, id', [$idReunion])->fetchAll();
    }

    public function guardarAsistencia(int $idReunion, int $idUsuario, string $nombre, bool $ira): void
    {
        $this->ejecutar('INSERT INTO reuniones_asistencia (id_reunion, id_usuario, usuario_nombre, ira) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE usuario_nombre = VALUES(usuario_nombre), ira = VALUES(ira)',
            [$idReunion, $idUsuario, $nombre, (int) $ira]);
    }

    public function borrarAsistencia(int $idReunion, int $idUsuario): void
    {
        $this->ejecutar('DELETE FROM reuniones_asistencia WHERE id_reunion = ? AND id_usuario = ?', [$idReunion, $idUsuario]);
    }

    // ---------- Reunión en curso (E-65) ----------

    // Apunta que la reunión ha cambiado. Lo pedagógico no sube la versión común, para que quien no
    // puede verlo no sepa ni que ha pasado algo.
    // $texto: si solo ha cambiado un texto del acta, cuál ([punto, campo]), o [] si ya lo sabe el
    // servidor en directo. $reiniciar: el punto, si ha cambiado quién puede verlo.
    public function marcarCambio(int $idReunion, bool $soloPedagogico = false, ?array $texto = null, ?int $reiniciar = null): void
    {
        $this->apuntarCambio($idReunion, $texto, $reiniciar);
        $this->ejecutar('UPDATE reuniones SET version = version + 1' . ($soloPedagogico ? '' : ', version_comun = version_comun + 1')
            . ' WHERE id = ?', [$idReunion]);
    }

    // Lo que se ve en todas las que no han terminado: los apartados, las tareas por revisar o qué
    // reuniones hay.
    public function marcarCambioEnActivas(bool $soloPedagogico = false): void
    {
        $this->colocarPuntosDeTareas();
        foreach ($this->reunionesActivas() as $reunion) {
            $this->marcarCambio((int) $reunion['id'], $soloPedagogico);
        }
    }

    public function hayOtraEnCurso(int $idReunion): bool
    {
        return (bool) $this->ejecutar("SELECT id FROM reuniones WHERE estado = 'en_curso' AND id <> ? FOR UPDATE",
            [$idReunion])->fetchColumn();
    }

    // Guarda cómo están los puntos y sus respuestas en ese momento.
    public function iniciarReunion(int $id): void
    {
        $this->ejecutar("UPDATE reuniones SET estado = 'en_curso', iniciada_en = NOW() WHERE id = ?", [$id]);
        // Alguna tarea puede pasar a revisarse en esta.
        $this->colocarPuntosDeTareas();
        $this->ejecutar('UPDATE reuniones_pasos ps
            JOIN reuniones_puntos p ON p.id = ps.id_punto
            ' . self::APARTADO . '
            SET ps.inicio_titulo = p.titulo, ps.inicio_explicacion = p.explicacion, ps.inicio_apartado = a.nombre
            WHERE ps.id_reunion = ?', [$id]);
        $this->copiarRespuestas($id, null);
    }

    // Las de todos los puntos de la reunión o, con $idPunto, las de uno que entra con ella empezada.
    public function copiarRespuestas(int $idReunion, ?int $idPunto): void
    {
        $this->ejecutar('INSERT INTO reuniones_respuestas_inicio (id_punto, id_reunion, usuario_nombre, texto)
            SELECT ps.id_punto, ps.id_reunion, re.usuario_nombre, re.texto
            FROM reuniones_pasos ps JOIN reuniones_respuestas re ON re.id_punto = ps.id_punto
            WHERE ps.id_reunion = ?' . ($idPunto === null ? '' : ' AND ps.id_punto = ?') . '
                AND NOT EXISTS (SELECT 1 FROM reuniones_respuestas_inicio ri
                    WHERE ri.id_punto = ps.id_punto AND ri.id_reunion = ps.id_reunion)
            ORDER BY re.id',
            $idPunto === null ? [$idReunion] : [$idReunion, $idPunto]);
    }

    public function respuestasAlEmpezar(int $idReunion, bool $verPedagogicos): array
    {
        return $this->ejecutar('SELECT ri.id_punto, NULL AS id_usuario, ri.usuario_nombre AS nombre, ri.texto
            FROM reuniones_respuestas_inicio ri
            JOIN reuniones_puntos p ON p.id = ri.id_punto
            WHERE ri.id_reunion = ?' . self::filtroPedagogico($verPedagogicos) . '
            ORDER BY ri.id', [$idReunion])->fetchAll();
    }

    public function terminarReunion(int $id): void
    {
        $this->ejecutar('UPDATE reuniones_encuestas SET cerrada = 1 WHERE id_reunion = ?', [$id]);
        $this->ejecutar("UPDATE reuniones SET estado = 'por_revisar', terminada_en = NOW() WHERE id = ?", [$id]);
    }

    public function ponerEncargado(int $idReunion, ?int $idUsuario, ?string $nombre): void
    {
        $this->ejecutar('UPDATE reuniones SET id_encargado = ?, encargado_nombre = ? WHERE id = ?', [$idUsuario, $nombre, $idReunion]);
    }

    public function guardarPapel(int $idReunion, int $idUsuario, string $nombre, string $papel): void
    {
        $this->ejecutar('INSERT INTO reuniones_asistencia (id_reunion, id_usuario, usuario_nombre, papel, asistio) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE usuario_nombre = VALUES(usuario_nombre), papel = VALUES(papel), asistio = VALUES(asistio)',
            [$idReunion, $idUsuario, $nombre, $papel, 1]);
    }

    public function corregirAsistencia(int $idReunion, int $idUsuario, string $nombre, bool $asistio): void
    {
        $this->ejecutar('INSERT INTO reuniones_asistencia (id_reunion, id_usuario, usuario_nombre, asistio) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE asistio = VALUES(asistio)', [$idReunion, $idUsuario, $nombre, (int) $asistio]);
    }

    // Si alguien con el permiso de las actas ya la está tomando.
    public function actaCubierta(int $idReunion): bool
    {
        return (bool) $this->ejecutar("SELECT 1 FROM reuniones_asistencia ra
            JOIN (" . SQL_PERMISOS_USUARIOS . ") pu ON pu.id_usuario = ra.id_usuario AND pu.codigo_permiso = 'reuniones.revisar_actas'
            WHERE ra.id_reunion = ? AND ra.papel = 'acta' LIMIT 1", [$idReunion])->fetchColumn();
    }

    // ---------- Archivos de Puntos y Actas (E-67) ----------

    // Trozo de WHERE y sus parámetros: que $busqueda esté en el lugar de la reunión o en alguna de esas
    // columnas de sus puntos. $columnas es SQL fijo de esta clase.
    private static function filtroBusqueda(string $busqueda, array $columnas, bool $verPedagogicos): array
    {
        if ($busqueda === '') {
            return ['', []];
        }
        $patron = '%' . addcslashes($busqueda, '\\%_') . '%';
        return [' AND (r.lugar LIKE ? OR EXISTS (SELECT 1 FROM reuniones_pasos ps JOIN reuniones_puntos p ON p.id = ps.id_punto
            WHERE ps.id_reunion = r.id' . self::filtroPedagogico($verPedagogicos)
            . ' AND (' . implode(' OR ', array_map(fn($columna) => $columna . ' LIKE ?', $columnas)) . ')))',
            array_fill(0, count($columnas) + 1, $patron)];
    }

    // Reuniones con cuántos puntos tienen o, si ya han empezado, tenían al empezar. La más reciente, primero.
    public function reunionesConPuntos(string $busqueda, bool $verPedagogicos): array
    {
        [$filtro, $parametros] = self::filtroBusqueda($busqueda, ["IF(r.estado = 'abierta', p.titulo, ps.inicio_titulo)", "IF(r.estado = 'abierta', p.explicacion, ps.inicio_explicacion)"], $verPedagogicos);
        return $this->ejecutar("SELECT r.id, r.fecha, r.lugar, r.estado, (SELECT COUNT(*) FROM reuniones_pasos ps
                JOIN reuniones_puntos p ON p.id = ps.id_punto
                WHERE ps.id_reunion = r.id AND (r.estado = 'abierta' OR ps.inicio_titulo IS NOT NULL)
                    AND NOT EXISTS (SELECT 1 FROM reuniones_tareas t WHERE t.id_punto_revision = p.id)" . self::filtroPedagogico($verPedagogicos) . ") AS puntos
            FROM reuniones r WHERE r.contenido_borrado = 0" . $filtro . ' ORDER BY r.fecha DESC, r.id DESC', $parametros)->fetchAll();
    }

    // Los puntos tal como estaban al empezar la reunión. $deTareas: los de las tareas por revisar, o los demás.
    public function puntosAlEmpezar(int $idReunion, bool $verPedagogicos, bool $deTareas = false): array
    {
        return $this->ejecutar('SELECT p.id, ps.inicio_titulo AS titulo, ps.inicio_explicacion AS explicacion,
                NULLIF(ps.inicio_apartado, "") AS apartado_nombre, p.autor_nombre AS autor, p.pedagogico
            FROM reuniones_pasos ps
            JOIN reuniones_puntos p ON p.id = ps.id_punto
            LEFT JOIN reuniones_apartados a ON a.nombre = ps.inicio_apartado
                AND (a.id_reunion IS NULL OR a.id_reunion = ps.id_reunion)
            WHERE ps.id_reunion = ? AND ps.inicio_titulo IS NOT NULL AND ' . ($deTareas ? '' : 'NOT ')
                . 'EXISTS (SELECT 1 FROM reuniones_tareas t WHERE t.id_punto_revision = p.id)' . self::filtroPedagogico($verPedagogicos) . '
            GROUP BY p.id, ps.id_reunion
            ORDER BY ps.inicio_apartado IS NULL, MIN(a.orden) IS NULL, MIN(a.orden), ps.inicio_apartado, p.id', [$idReunion])->fetchAll();
    }

    // Una fila por versión archivada: la reunión más reciente y su última versión, primero.
    public function actas(string $busqueda, bool $verPedagogicos): array
    {
        [$filtro, $parametros] = self::filtroBusqueda($busqueda,
            ['COALESCE(ps.final_titulo, p.titulo)', 'ps.acta', 'ps.conclusion'], $verPedagogicos);
        return $this->ejecutar('SELECT r.id, r.fecha, r.lugar, r.estado, r.contenido_borrado, ra.id AS acta, ra.numero, ra.archivada_en, ra.archivada_por_nombre
            FROM reuniones_actas ra JOIN reuniones r ON r.id = ra.id_reunion
            WHERE TRUE' . $filtro . ' ORDER BY r.fecha DESC, r.id DESC, ra.numero DESC', $parametros)->fetchAll();
    }

    public function reunionesPorRevisar(): array
    {
        return $this->ejecutar("SELECT id, fecha, lugar FROM reuniones WHERE estado = 'por_revisar' ORDER BY fecha, id")->fetchAll();
    }

    public function acta(int $id): ?array
    {
        return $this->ejecutar('SELECT ra.*, r.fecha, r.estado, r.contenido_borrado FROM reuniones_actas ra JOIN reuniones r ON r.id = ra.id_reunion
            WHERE ra.id = ?', [$id])->fetch() ?: null;
    }

    // ---------- Adjuntos y encuestas (E-69) ----------

    public function adjuntosDePuntos(array $idsPuntos, bool $verPedagogicos): array
    {
        return !$idsPuntos ? [] : $this->ejecutar('SELECT ad.id, ad.id_punto, ad.nombre, ad.enlace, ad.autor_nombre AS autor
            FROM reuniones_adjuntos ad JOIN reuniones_puntos p ON p.id = ad.id_punto
            WHERE ad.id_punto IN (' . implode(',', array_fill(0, count($idsPuntos), '?')) . ')' . self::filtroPedagogico($verPedagogicos) . '
            ORDER BY ad.id', array_values($idsPuntos))->fetchAll();
    }

    // null si no existe o si es de un punto pedagógico y quien pregunta no puede verlo.
    public function adjunto(int $id, bool $verPedagogicos): ?array
    {
        return $this->ejecutar('SELECT ad.id, ad.id_punto, ad.nombre, ad.archivo FROM reuniones_adjuntos ad
            JOIN reuniones_puntos p ON p.id = ad.id_punto WHERE ad.id = ?' . self::filtroPedagogico($verPedagogicos), [$id])->fetch() ?: null;
    }

    public function crearAdjunto(int $idPunto, string $nombre, ?string $archivo, ?string $enlace, string $autor): int
    {
        $this->ejecutar('INSERT INTO reuniones_adjuntos (id_punto, nombre, archivo, enlace, autor_nombre) VALUES (?, ?, ?, ?, ?)',
            [$idPunto, $nombre, $archivo, $enlace, $autor]);
        return (int) $this->db->lastInsertId();
    }

    public function borrarAdjunto(array $adjunto): void
    {
        $this->ejecutar('DELETE FROM reuniones_adjuntos WHERE id = ?', [$adjunto['id']]);
        if ($adjunto['archivo'] !== null) {
            $this->sobrantes[] = $adjunto['archivo'];
        }
    }

    // $condicion: SQL fijo de esta clase. Cada una con sus opciones y, si no es anónima, quién ha elegido cada una.
    private function consultarEncuestas(string $condicion, int $parametro, bool $verPedagogicos): array
    {
        $encuestas = [];
        foreach ($this->ejecutar('SELECT e.id, e.id_punto, e.id_reunion, e.pregunta, e.varias, e.anonima, e.cerrada,
                (SELECT COUNT(*) FROM reuniones_encuestas_votantes v WHERE v.id_encuesta = e.id) AS votantes
            FROM reuniones_encuestas e JOIN reuniones_puntos p ON p.id = e.id_punto
            WHERE ' . $condicion . self::filtroPedagogico($verPedagogicos) . ' ORDER BY e.id', [$parametro]) as $fila) {
            $encuestas[$fila['id']] = $fila + ['opciones' => []];
        }
        if (!$encuestas) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($encuestas), '?'));
        foreach ($this->ejecutar("SELECT id, id_encuesta, texto, votos FROM reuniones_encuestas_opciones
            WHERE id_encuesta IN ({$marcas}) ORDER BY id", array_keys($encuestas)) as $opcion) {
            $encuestas[$opcion['id_encuesta']]['opciones'][$opcion['id']] = ['id' => $opcion['id'], 'texto' => $opcion['texto'],
                'votos' => (int) $opcion['votos'], 'personas' => []];
        }
        foreach ($this->ejecutar("SELECT o.id_encuesta, v.id_opcion, v.id_usuario, v.usuario_nombre AS nombre
            FROM reuniones_encuestas_votos v JOIN reuniones_encuestas_opciones o ON o.id = v.id_opcion
            WHERE o.id_encuesta IN ({$marcas}) ORDER BY v.id", array_keys($encuestas)) as $voto) {
            $opcion = &$encuestas[$voto['id_encuesta']]['opciones'][$voto['id_opcion']];
            $opcion['votos']++;
            $opcion['personas'][] = ['id_usuario' => $voto['id_usuario'], 'nombre' => $voto['nombre']];
            unset($opcion);
        }
        return array_values($encuestas);
    }

    public function encuestas(int $idReunion, bool $verPedagogicos): array
    {
        return $this->consultarEncuestas('e.id_reunion = ?', $idReunion, $verPedagogicos);
    }

    public function encuesta(int $id, bool $verPedagogicos): ?array
    {
        return $this->consultarEncuestas('e.id = ?', $id, $verPedagogicos)[0] ?? null;
    }

    public function hayEncuestas(int $idPunto): bool
    {
        return (bool) $this->ejecutar('SELECT 1 FROM reuniones_encuestas WHERE id_punto = ? LIMIT 1', [$idPunto])->fetchColumn();
    }

    // Encuestas de esa reunión en las que ya ha votado esa persona.
    public function votadas(int $idReunion, int $idUsuario): array
    {
        return $this->ejecutar('SELECT v.id_encuesta FROM reuniones_encuestas_votantes v JOIN reuniones_encuestas e ON e.id = v.id_encuesta
            WHERE e.id_reunion = ? AND v.id_usuario = ?', [$idReunion, $idUsuario])->fetchAll(PDO::FETCH_COLUMN);
    }

    public function crearEncuesta(int $idPunto, int $idReunion, string $pregunta, array $opciones, bool $varias, bool $anonima): int
    {
        $this->ejecutar('INSERT INTO reuniones_encuestas (id_punto, id_reunion, pregunta, varias, anonima) VALUES (?, ?, ?, ?, ?)',
            [$idPunto, $idReunion, $pregunta, (int) $varias, (int) $anonima]);
        $id = (int) $this->db->lastInsertId();
        foreach ($opciones as $opcion) {
            $this->ejecutar('INSERT INTO reuniones_encuestas_opciones (id_encuesta, texto) VALUES (?, ?)', [$id, $opcion]);
        }
        return $id;
    }

    // En una anónima solo suma: quién ha votado queda apartado de qué se ha votado.
    public function votar(array $encuesta, array $opciones, int $idUsuario, string $nombre): void
    {
        $this->ejecutar('INSERT IGNORE INTO reuniones_encuestas_votantes (id_encuesta, id_usuario) VALUES (?, ?)', [$encuesta['id'], $idUsuario]);
        if (!$encuesta['anonima']) {
            $this->ejecutar('DELETE v FROM reuniones_encuestas_votos v JOIN reuniones_encuestas_opciones o ON o.id = v.id_opcion
                WHERE o.id_encuesta = ? AND v.id_usuario = ?', [$encuesta['id'], $idUsuario]);
            if (!$opciones) {
                $this->ejecutar('DELETE FROM reuniones_encuestas_votantes WHERE id_encuesta = ? AND id_usuario = ?', [$encuesta['id'], $idUsuario]);
            }
        }
        foreach ($opciones as $opcion) {
            if ($encuesta['anonima']) {
                $this->ejecutar('UPDATE reuniones_encuestas_opciones SET votos = votos + 1 WHERE id = ?', [$opcion]);
            } else {
                $this->ejecutar('INSERT INTO reuniones_encuestas_votos (id_opcion, id_usuario, usuario_nombre) VALUES (?, ?, ?)',
                    [$opcion, $idUsuario, $nombre]);
            }
        }
    }

    public function cerrarEncuesta(int $id): void
    {
        $this->ejecutar('UPDATE reuniones_encuestas SET cerrada = 1 WHERE id = ?', [$id]);
    }

    public function borrarEncuesta(int $id): void
    {
        $this->ejecutar('DELETE FROM reuniones_encuestas WHERE id = ?', [$id]);
    }

    // ---------- Avisos (E-71) ----------

    // Las que no han empezado, desde un momento, con lo que ha dicho esa persona: ira = 1, 0 o null.
    public function porCelebrar(int $idUsuario, string $desde): array
    {
        return $this->ejecutar("SELECT r.id, r.fecha, r.lugar, ra.ira FROM reuniones r
            LEFT JOIN reuniones_asistencia ra ON ra.id_reunion = r.id AND ra.id_usuario = ?
            WHERE r.estado = 'abierta' AND r.fecha > ? ORDER BY r.fecha, r.id", [$idUsuario, $desde])->fetchAll();
    }

    // La última versión del acta de cada reunión, si se archivó después de un momento.
    public function actasDesde(string $desde): array
    {
        return $this->ejecutar("SELECT ra.id, ra.id_reunion, r.fecha FROM reuniones_actas ra JOIN reuniones r ON r.id = ra.id_reunion
            WHERE r.estado = 'archivada' AND ra.archivada_en >= ?
                AND ra.numero = (SELECT MAX(numero) FROM reuniones_actas WHERE id_reunion = r.id)
            ORDER BY ra.id", [$desde])->fetchAll();
    }

    public function ultimaActa(int $idReunion): ?int
    {
        return $this->ejecutar('SELECT id FROM reuniones_actas WHERE id_reunion = ? ORDER BY numero DESC LIMIT 1',
            [$idReunion])->fetchColumn() ?: null;
    }

    // $archivos y $contenidos: el de los monitores y el del comité.
    public function archivarActa(int $idReunion, string $nombre, array $archivos, array $contenidos): void
    {
        $numero = (int) $this->ejecutar('SELECT COALESCE(MAX(numero), 0) + 1 FROM reuniones_actas WHERE id_reunion = ?',
            [$idReunion])->fetchColumn();
        $this->ejecutar('INSERT INTO reuniones_actas (id_reunion, numero, archivada_por_nombre, archivo_monitores, archivo_comite,
                contenido_monitores, contenido_comite)
            VALUES (?, ?, ?, ?, ?, ?, ?)', [$idReunion, $numero, $nombre, ...$archivos, ...$contenidos]);
        $this->ejecutar("UPDATE reuniones SET estado = 'archivada' WHERE id = ?", [$idReunion]);
    }

    public function reabrirActa(int $idReunion): void
    {
        $this->ejecutar("UPDATE reuniones SET estado = 'por_revisar' WHERE id = ?", [$idReunion]);
    }

    // ---------- Tareas (E-66) ----------

    // Reunión en la que toca revisar una tarea (alias t), o NULL si no hay: la que está en curso o la
    // más próxima, posterior a la última en la que se habló de ella y no antes de su fecha.
    private const DESTINO_TAREA = "(SELECT r.id FROM reuniones r
        WHERE r.estado IN ('abierta', 'en_curso')
            AND (t.id_base IS NULL OR (r.id <> t.id_base AND r.fecha >= (SELECT b.fecha FROM reuniones b WHERE b.id = t.id_base)))
            AND (t.fecha_limite IS NULL OR DATE(r.fecha) >= t.fecha_limite)
        ORDER BY r.estado = 'abierta', r.fecha, r.id LIMIT 1)";

    // Las de una persona, por su nombre o por uno de sus cargos.
    private const TAREA_PROPIA = 'EXISTS (SELECT 1 FROM reuniones_tareas_para tp WHERE tp.id_tarea = t.id
        AND (tp.id_usuario = ? OR tp.codigo_rol IN (SELECT ur.codigo_rol FROM usuarios_roles ur
            JOIN roles ro ON ro.codigo = ur.codigo_rol AND ro.activo = 1 WHERE ur.id_usuario = ?)))';

    // Única consulta que lee tareas. $condicion es SQL fijo de esta clase. Lo que se dijo de cada una
    // en $idReunion sale en resultado, nota y nueva_fecha.
    private function consultarTareas(string $condicion, array $parametros, bool $verPedagogicos, ?int $idReunion = null): array
    {
        $tareas = $this->ejecutar('SELECT t.id, t.id_punto, t.texto, t.fecha_limite, t.estado, t.cerrada, t.hecha_por_nombre,
                t.id_origen, t.id_base, t.id_anterior, t.id_punto_revision, o.fecha AS origen,
                (SELECT ra.id FROM reuniones_actas ra WHERE ra.id_reunion = t.id_origen ORDER BY ra.numero DESC LIMIT 1) AS acta_origen,
                EXISTS (SELECT 1 FROM reuniones_tareas ts WHERE ts.id_anterior = t.id) AS tiene_siguiente, o.estado AS estado_origen, p.titulo AS punto_titulo, p.pedagogico,
                rv.id AS revision, rv.resultado, rv.nota, rv.fecha_limite AS nueva_fecha, ' . self::DESTINO_TAREA . ' AS destino
            FROM reuniones_tareas t
            JOIN reuniones_puntos p ON p.id = t.id_punto
            LEFT JOIN reuniones o ON o.id = t.id_origen
            LEFT JOIN reuniones_tareas_revisiones rv ON rv.id_tarea = t.id AND rv.id_reunion = ?
            WHERE (' . $condicion . ')' . self::filtroPedagogico($verPedagogicos) . '
            ORDER BY t.id', [$idReunion, ...$parametros])->fetchAll();
        if (!$tareas) {
            return [];
        }
        $para = [];
        foreach ($this->ejecutar('SELECT tp.id_tarea, tp.id_usuario, tp.codigo_rol, COALESCE(ro.nombre, tp.nombre) AS nombre
                FROM reuniones_tareas_para tp LEFT JOIN roles ro ON ro.codigo = tp.codigo_rol
                WHERE tp.id_tarea IN (' . implode(',', array_fill(0, count($tareas), '?')) . ') ORDER BY tp.id',
                array_column($tareas, 'id'))->fetchAll() as $fila) {
            $para[$fila['id_tarea']][] = $fila;
        }
        return array_map(fn($tarea) => $tarea + ['para' => $para[$tarea['id']] ?? []], $tareas);
    }

    // Las que se revisan en esa reunión. Con null, las que esperan a que haya una.
    public function tareasPorRevisar(?int $idReunion, bool $verPedagogicos): array
    {
        return $idReunion === null
            ? $this->consultarTareas('t.cerrada = 0 AND ' . self::DESTINO_TAREA . ' IS NULL', [], $verPedagogicos)
            : $this->consultarTareas('EXISTS (SELECT 1 FROM reuniones_pasos ps
                WHERE ps.id_punto = t.id_punto_revision AND ps.id_reunion = ?)', [$idReunion], $verPedagogicos, $idReunion);
    }

    // E-81: pone al día el punto en el que se revisa cada tarea y lo deja en la reunión que le toca. Los pasos por
    // las reuniones en las que ya se ha revisado se quedan. Solo escribe lo que cambia.
    private function colocarPuntosDeTareas(): void
    {
        $pasos = [];
        foreach ($this->ejecutar("SELECT ps.id_punto, ps.id_reunion, ps.movido, r.estado IN ('abierta', 'en_curso') AS activa,
                EXISTS (SELECT 1 FROM reuniones_tareas_revisiones rv WHERE rv.id_tarea = t.id AND rv.id_reunion = ps.id_reunion) AS revisada
            FROM reuniones_pasos ps JOIN reuniones_tareas t ON t.id_punto_revision = ps.id_punto
            JOIN reuniones r ON r.id = ps.id_reunion")->fetchAll() as $paso) {
            $pasos[$paso['id_punto']][] = $paso;
        }
        foreach ($this->ejecutar('SELECT t.id, t.texto, t.cerrada, p.pedagogico, t.id_punto_revision AS punto,
                v.titulo, v.pedagogico AS oculto, IF(t.cerrada, t.id_base, ' . self::DESTINO_TAREA . ') AS sitio
            FROM reuniones_tareas t JOIN reuniones_puntos p ON p.id = t.id_punto
            LEFT JOIN reuniones_puntos v ON v.id = t.id_punto_revision
            WHERE t.cerrada = 0 OR v.id IS NOT NULL')->fetchAll() as $tarea) {
            $punto = $tarea['punto'];
            $suyos = $pasos[$punto] ?? [];
            if ($punto === null) {
                $this->ejecutar("INSERT INTO reuniones_puntos (titulo, pedagogico, autor_nombre) VALUES (?, ?, '')",
                    [$tarea['texto'], $tarea['pedagogico']]);
                $punto = (int) $this->db->lastInsertId();
                $this->ejecutar('UPDATE reuniones_tareas SET id_punto_revision = ? WHERE id = ?', [$punto, $tarea['id']]);
            } elseif ($tarea['texto'] !== $tarea['titulo'] || $tarea['pedagogico'] !== $tarea['oculto']) {
                $this->ejecutar('UPDATE reuniones_puntos SET titulo = ?, pedagogico = ? WHERE id = ?',
                    [$tarea['texto'], $tarea['pedagogico'], $punto]);
                foreach ($suyos as $paso) {
                    if ($paso['activa']) {
                        $this->apuntarCambio((int) $paso['id_reunion'], null, $tarea['pedagogico'] === $tarea['oculto'] ? null : (int) $punto);
                    }
                }
            }
            $colocado = (bool) $tarea['cerrada'] || $tarea['sitio'] === null;
            foreach ($suyos as $paso) {
                $aqui = $paso['id_reunion'] === $tarea['sitio'];
                $colocado = $colocado || $aqui;
                if (!$aqui && !$paso['revisada']) {
                    $this->ejecutar('DELETE FROM reuniones_pasos WHERE id_punto = ? AND id_reunion = ?', [$punto, $paso['id_reunion']]);
                } elseif ((bool) $paso['movido'] === $aqui) {
                    $this->ejecutar('UPDATE reuniones_pasos SET movido = ? WHERE id_punto = ? AND id_reunion = ?',
                        [(int) !$aqui, $punto, $paso['id_reunion']]);
                }
            }
            if (!$colocado) {
                $this->ejecutar('INSERT INTO reuniones_pasos (id_punto, id_reunion) VALUES (?, ?)', [$punto, $tarea['sitio']]);
            }
        }
    }

    // Si en esa reunión se ha escrito, votado o encargado algo al hablar de una tarea.
    public function seHaTratado(array $tarea, int $idReunion): bool
    {
        return (bool) $this->ejecutar('SELECT EXISTS (SELECT 1 FROM reuniones_pasos WHERE id_punto = ? AND id_reunion = ?
                AND (acta IS NOT NULL OR conclusion IS NOT NULL))
            OR EXISTS (SELECT 1 FROM reuniones_encuestas WHERE id_punto = ? AND id_reunion = ?)
            OR EXISTS (SELECT 1 FROM reuniones_tareas WHERE id_anterior = ? AND id_origen = ?)',
            [$tarea['id_punto_revision'], $idReunion, $tarea['id_punto_revision'], $idReunion, $tarea['id'], $idReunion])->fetchColumn();
    }

    public function tareasDePuntos(array $idsPuntos, bool $verPedagogicos): array
    {
        return !$idsPuntos ? [] : $this->consultarTareas('t.id_punto IN ('
            . implode(',', array_fill(0, count($idsPuntos), '?')) . ')', array_values($idsPuntos), $verPedagogicos);
    }

    // E-80: las que se han puesto en esa reunión al revisar otras.
    public function tareasDeRevision(int $idReunion, bool $verPedagogicos): array
    {
        return $this->consultarTareas('t.id_anterior IS NOT NULL AND t.id_origen = ?', [$idReunion], $verPedagogicos);
    }

    // Qué se dijo de esas tareas en cada reunión, por fecha, con la última versión de su acta.
    public function revisionesDe(array $idsTareas): array
    {
        return $this->ejecutar('SELECT rv.id_tarea, rv.resultado, rv.nota, rv.fecha_limite, r.id AS reunion, r.fecha,
                ps.acta AS texto_acta, ps.conclusion,
                (SELECT ra.id FROM reuniones_actas ra WHERE ra.id_reunion = r.id ORDER BY ra.numero DESC LIMIT 1) AS acta
            FROM reuniones_tareas_revisiones rv JOIN reuniones r ON r.id = rv.id_reunion
            JOIN reuniones_tareas t ON t.id = rv.id_tarea
            LEFT JOIN reuniones_pasos ps ON ps.id_punto = t.id_punto_revision AND ps.id_reunion = rv.id_reunion
            WHERE rv.id_tarea IN (' . implode(',', array_fill(0, count($idsTareas), '?')) . ')
            ORDER BY r.fecha, r.id', array_values($idsTareas))->fetchAll();
    }

    public function tareasPendientesDe(int $idUsuario, bool $verPedagogicos): array
    {
        return $this->consultarTareas("t.estado = 'pendiente' AND " . self::TAREA_PROPIA, [$idUsuario, $idUsuario], $verPedagogicos);
    }

    // null si no existe o si es de un punto pedagógico y quien pregunta no puede verlo. $idUsuario: solo
    // si es suya.
    public function tarea(int $id, bool $verPedagogicos, ?int $idReunion = null, ?int $idUsuario = null): ?array
    {
        return $this->consultarTareas('t.id = ?' . ($idUsuario === null ? '' : ' AND ' . self::TAREA_PROPIA),
            $idUsuario === null ? [$id] : [$id, $idUsuario, $idUsuario], $verPedagogicos, $idReunion)[0] ?? null;
    }

    // Una tarea se bloquea con su punto, igual que todo lo que cuelga de él.
    public function bloquearPuntoDeTarea(int $id): void
    {
        $this->ejecutar('SELECT p.id FROM reuniones_puntos p
            WHERE p.id = (SELECT id_punto FROM reuniones_tareas WHERE id = ?) FOR UPDATE', [$id])->fetch();
    }

    // A quién se le puede dar una tarea: quien participa en las reuniones y, si el punto es
    // pedagógico, puede verlo; y los cargos del grupo, por comisiones (E-75), también los que no tenga
    // ninguna de esas personas (nadie). Los básicos (monitor, administrador…) no: son tipos de cuenta.
    public function destinatarios(bool $pedagogico): array
    {
        $con = fn(string $columna, string $permiso) => " AND EXISTS (SELECT 1 FROM (" . SQL_PERMISOS_USUARIOS . ") pu
            WHERE pu.id_usuario = {$columna} AND pu.codigo_permiso = '{$permiso}')";
        $pueden = fn(string $columna) => $con($columna, 'reuniones.participar')
            . ($pedagogico ? $con($columna, 'reuniones.ver_pedagogicos') : '');
        return [
            'personas' => $this->ejecutar("SELECT u.id, TRIM(CONCAT(u.nombre, ' ', u.apellidos)) AS nombre FROM usuarios u
                WHERE TRUE" . $pueden('u.id') . ' ORDER BY u.nombre, u.apellidos, u.id')->fetchAll(),
            'cargos' => array_map(fn($cargo) => ['nadie' => (bool) $cargo['nadie']] + $cargo,
                $this->ejecutar('SELECT ro.codigo AS id, ro.nombre, c.nombre AS comision,
                    NOT EXISTS (SELECT 1 FROM usuarios_roles ur WHERE ur.codigo_rol = ro.codigo' . $pueden('ur.id_usuario') . ') AS nadie
                FROM roles ro LEFT JOIN comisiones c ON c.codigo = ro.comision
                WHERE ro.activo = 1 AND ro.basico = 0
                ORDER BY c.codigo IS NULL, c.orden, c.nombre, ro.orden, ro.nombre')->fetchAll()),
        ];
    }

    // $para: [['usuario' => id o null, 'cargo' => código o null, 'nombre' => …], …]
    public function guardarTarea(?int $id, int $idPunto, int $idReunion, string $texto, ?string $fecha, array $para,
        ?int $idAnterior = null): int
    {
        if ($id === null) {
            $this->ejecutar('INSERT INTO reuniones_tareas (id_punto, id_origen, id_base, texto, fecha_limite, id_anterior) VALUES (?, ?, ?, ?, ?, ?)',
                [$idPunto, $idReunion, $idReunion, $texto, $fecha, $idAnterior]);
            $id = (int) $this->db->lastInsertId();
        } else {
            $this->ejecutar('UPDATE reuniones_tareas SET texto = ?, fecha_limite = ? WHERE id = ?', [$texto, $fecha, $id]);
            $this->ejecutar('DELETE FROM reuniones_tareas_para WHERE id_tarea = ?', [$id]);
        }
        foreach ($para as $quien) {
            $this->ejecutar('INSERT INTO reuniones_tareas_para (id_tarea, id_usuario, codigo_rol, nombre) VALUES (?, ?, ?, ?)',
                [$id, $quien['usuario'], $quien['cargo'], $quien['nombre']]);
        }
        return $id;
    }

    public function borrarTarea(int $id): void
    {
        $this->borrarTareas('t.id = ?', $id);
    }

    // Con el punto en el que se revisa cada una. $condicion: SQL fijo de esta clase.
    private function borrarTareas(string $condicion, int $parametro): void
    {
        $puntos = $this->ejecutar('SELECT t.id_punto_revision FROM reuniones_tareas t
            WHERE t.id_punto_revision IS NOT NULL AND ' . $condicion, [$parametro])->fetchAll(PDO::FETCH_COLUMN);
        $this->ejecutar('DELETE t FROM reuniones_tareas t WHERE ' . $condicion, [$parametro]);
        foreach ($puntos as $punto) {
            $this->borrarPunto((int) $punto);
        }
    }

    // $nombre: quien la ha hecho; null, vuelve a estar pendiente.
    public function marcarTarea(int $id, ?string $nombre): void
    {
        $this->ejecutar('UPDATE reuniones_tareas SET estado = ?, hecha_por_nombre = ? WHERE id = ?',
            [$nombre === null ? 'pendiente' : 'hecha', $nombre, $id]);
    }

    public function revisarTarea(int $id, int $idReunion, string $resultado, ?string $fecha): void
    {
        $this->ejecutar('INSERT INTO reuniones_tareas_revisiones (id_tarea, id_reunion, resultado, fecha_limite) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE resultado = VALUES(resultado), fecha_limite = VALUES(fecha_limite)',
            [$id, $idReunion, $resultado, $fecha]);
        $this->ejecutar("UPDATE reuniones_tareas SET estado = ?, cerrada = ?, id_base = ?, fecha_limite = ?,
            hecha_por_nombre = IF(? = 'hecha', hecha_por_nombre, NULL) WHERE id = ?",
            [$resultado, (int) ($resultado !== 'pendiente'), $idReunion, $fecha, $resultado, $id]);
    }

    // Quien puede participar en las reuniones, con su asistencia a esta.
    public function personas(int $idReunion): array
    {
        return $this->ejecutar("SELECT u.id, TRIM(CONCAT(u.nombre, ' ', u.apellidos)) AS nombre, COALESCE(ra.asistio, 0) AS asistio
            FROM usuarios u
            JOIN (" . SQL_PERMISOS_USUARIOS . ") pu ON pu.id_usuario = u.id AND pu.codigo_permiso = 'reuniones.participar'
            LEFT JOIN reuniones_asistencia ra ON ra.id_usuario = u.id AND ra.id_reunion = ?
            ORDER BY u.nombre, u.apellidos, u.id", [$idReunion])->fetchAll();
    }

    public function tacharPunto(int $idPunto, int $idReunion, bool $tachado): void
    {
        $this->ejecutar('UPDATE reuniones_pasos SET tachado = ? WHERE id_punto = ? AND id_reunion = ?',
            [(int) $tachado, $idPunto, $idReunion]);
    }

    // La abierta más próxima a partir de la fecha de la indicada.
    public function siguienteAbierta(int $idReunion): ?int
    {
        return $this->ejecutar("SELECT r.id FROM reuniones r JOIN reuniones actual ON actual.id = ?
            WHERE r.estado = 'abierta' AND r.fecha >= actual.fecha ORDER BY r.fecha, r.id LIMIT 1 FOR UPDATE",
            [$idReunion])->fetchColumn() ?: null;
    }

    public function sinTachar(int $idReunion): array
    {
        return $this->ejecutar('SELECT ps.id_punto FROM reuniones_pasos ps WHERE ps.id_reunion = ? AND ps.tachado = 0 AND ps.movido = 0
                AND NOT EXISTS (SELECT 1 FROM reuniones_tareas t WHERE t.id_punto_revision = ps.id_punto)',
            [$idReunion])->fetchAll(PDO::FETCH_COLUMN);
    }

    // El paso se queda con una copia del punto: si después se edita, esta reunión no cambia.
    public function sacarPunto(int $idPunto, int $idReunion): void
    {
        $this->ejecutar("UPDATE reuniones_pasos ps
            JOIN reuniones_puntos p ON p.id = ps.id_punto
            " . self::APARTADO . "
            SET ps.movido = 1, ps.tachado = 0, ps.final_titulo = p.titulo, ps.final_explicacion = p.explicacion,
                ps.apartado_nombre = COALESCE(a.nombre, ''), ps.apartado_orden = a.orden
            WHERE ps.id_punto = ? AND ps.id_reunion = ?", [$idPunto, $idReunion]);
    }

    public function devolverPunto(int $idPunto, int $idReunion): void
    {
        $this->ejecutar('UPDATE reuniones_pasos SET movido = 0, final_titulo = NULL, final_explicacion = NULL,
            apartado_nombre = NULL, apartado_orden = NULL WHERE id_punto = ? AND id_reunion = ?', [$idPunto, $idReunion]);
    }

    // $campo: acta o conclusion, ya comprobado en el servicio.
    public function guardarTexto(int $idPunto, int $idReunion, string $campo, ?string $texto): void
    {
        $columna = ['acta' => 'acta', 'conclusion' => 'conclusion'][$campo];
        $this->ejecutar("UPDATE reuniones_pasos SET {$columna} = ?, {$columna}_revision = {$columna}_revision + 1
            WHERE id_punto = ? AND id_reunion = ?", [$texto, $idPunto, $idReunion]);
    }
}
