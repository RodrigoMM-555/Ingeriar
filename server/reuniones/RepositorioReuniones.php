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

    public function enTransaccion(callable $operacion): mixed
    {
        $this->db->beginTransaction();
        $this->cambios = [];
        try {
            $resultado = $operacion();
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        if ($this->cambios && $this->alConfirmar) {
            ($this->alConfirmar)($this->cambios);
        }
        return $resultado;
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
        return $this->ejecutar('SELECT id, fecha, lugar, estado, id_encargado, encargado_nombre AS encargado, version, version_comun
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

    // Todos los puntos en espera entran en la reunión. Primero se bloquean los puntos: si se crean
    // dos reuniones a la vez, la segunda ya ve lo que se ha llevado la primera.
    public function meterPuntosEnEspera(int $idReunion): void
    {
        $this->bloquearPuntos();
        $this->ejecutar('INSERT INTO reuniones_pasos (id_punto, id_reunion)
            SELECT p.id, ? FROM reuniones_puntos p
            WHERE NOT EXISTS (SELECT 1 FROM reuniones_pasos ps WHERE ps.id_punto = p.id AND ps.movido = 0)', [$idReunion]);
    }

    public function bloquearPuntos(): void
    {
        $this->ejecutar('SELECT id FROM reuniones_puntos FOR UPDATE')->fetchAll();
    }

    // ---------- Apartados ----------

    // Los predeterminados y los propios de la reunión indicada, en su orden (los propios, al final).
    public function apartados(?int $idReunion): array
    {
        return $this->ejecutar('SELECT id, nombre, comision, id_reunion AS reunion FROM reuniones_apartados
            WHERE id_reunion IS NULL OR id_reunion = ?
            ORDER BY id_reunion IS NOT NULL, orden, id', [$idReunion])->fetchAll();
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

    // Antes de cambiar un apartado (o todos, con null): las reuniones ya terminadas se quedan con
    // el nombre y el orden que tenía.
    public function conservarApartadoEnTerminadas(?int $idApartado): void
    {
        $this->ejecutar("UPDATE reuniones_pasos ps
            JOIN reuniones r ON r.id = ps.id_reunion AND r.estado IN ('por_revisar', 'archivada')
            JOIN reuniones_puntos p ON p.id = ps.id_punto
            JOIN reuniones_apartados a ON a.id = p.id_apartado
            SET ps.apartado_nombre = a.nombre, ps.apartado_orden = a.orden
            WHERE ps.apartado_nombre IS NULL" . ($idApartado === null ? '' : ' AND a.id = ?'),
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
                ps.id_reunion IS NOT NULL AND r.estado <> "abierta" AND ps.inicio_titulo IS NULL AS improvisado
            FROM reuniones_puntos p
            LEFT JOIN reuniones_pasos ps ON ps.id_punto = p.id AND ' . $paso . '
            LEFT JOIN reuniones r ON r.id = ps.id_reunion
            LEFT JOIN reuniones_apartados a ON a.id = p.id_apartado
            WHERE ' . $condicion . self::filtroPedagogico($verPedagogicos) . '
            ORDER BY COALESCE(ps.apartado_orden, a.orden) IS NULL, a.id_reunion IS NOT NULL,
                COALESCE(ps.apartado_orden, a.orden), a.id, p.id', $parametros)->fetchAll();
    }

    public function puntosDeReunion(int $idReunion, bool $verPedagogicos): array
    {
        return $this->consultarPuntos('ps.id_reunion = ?', [$idReunion], $verPedagogicos, 'TRUE');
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
        return $this->consultarPuntos('ps.id_punto IS NULL', [], $verPedagogicos);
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

    public function borrarPunto(int $id): void
    {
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

    // Un cambio en los apartados se ve en todas las que no han terminado.
    public function marcarCambioEnActivas(): void
    {
        foreach ($this->reunionesActivas() as $reunion) {
            $this->apuntarCambio((int) $reunion['id']);
        }
        $this->ejecutar("UPDATE reuniones SET version = version + 1, version_comun = version_comun + 1
            WHERE estado IN ('abierta', 'en_curso')");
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
        $this->ejecutar('UPDATE reuniones_pasos ps
            JOIN reuniones_puntos p ON p.id = ps.id_punto
            LEFT JOIN reuniones_apartados a ON a.id = p.id_apartado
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
            [$idReunion, $idUsuario, $nombre, $papel, (int) ($papel !== 'mirando')]);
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
        return $this->ejecutar('SELECT id_punto FROM reuniones_pasos WHERE id_reunion = ? AND tachado = 0 AND movido = 0',
            [$idReunion])->fetchAll(PDO::FETCH_COLUMN);
    }

    // El paso se queda con una copia del punto: si después se edita, esta reunión no cambia.
    public function sacarPunto(int $idPunto, int $idReunion): void
    {
        $this->ejecutar("UPDATE reuniones_pasos ps
            JOIN reuniones_puntos p ON p.id = ps.id_punto
            LEFT JOIN reuniones_apartados a ON a.id = p.id_apartado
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
