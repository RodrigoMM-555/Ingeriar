<?php

// SQL de las reuniones (E-63), siempre con consultas preparadas.
//
// Lo pedagógico se filtra aquí y solo aquí: todo método que lea puntos, o algo que cuelgue de
// ellos, recibe $verPedagogicos (el permiso de quien pregunta) y usa filtroPedagogico().

class RepositorioReuniones
{
    public function __construct(private PDO $db)
    {
    }

    public function enTransaccion(callable $operacion): mixed
    {
        $this->db->beginTransaction();
        try {
            $resultado = $operacion();
            $this->db->commit();
            return $resultado;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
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
        return $this->ejecutar('SELECT id, fecha, lugar, estado FROM reuniones WHERE id = ?'
            . ($bloquear ? ' FOR UPDATE' : ''), [$id])->fetch() ?: null;
    }

    // De la más próxima a la más lejana.
    public function reunionesAbiertas(): array
    {
        return $this->ejecutar("SELECT id, fecha, lugar, estado FROM reuniones
            WHERE estado = 'abierta' ORDER BY fecha, id")->fetchAll();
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
        $this->ejecutar('DELETE FROM reuniones WHERE id = ?', [$id]);
    }

    // Todos los puntos en espera entran en la reunión. Primero se bloquean los puntos: si se crean
    // dos reuniones a la vez, la segunda ya ve lo que se ha llevado la primera.
    public function meterPuntosEnEspera(int $idReunion): void
    {
        $this->ejecutar('SELECT id FROM reuniones_puntos FOR UPDATE')->fetchAll();
        $this->ejecutar('INSERT INTO reuniones_pasos (id_punto, id_reunion)
            SELECT p.id, ? FROM reuniones_puntos p
            WHERE NOT EXISTS (SELECT 1 FROM reuniones_pasos ps WHERE ps.id_punto = p.id)', [$idReunion]);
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

    // Única consulta que lee puntos. $condicion es SQL fijo de esta clase, nunca un dato.
    private function consultarPuntos(string $condicion, array $parametros, bool $verPedagogicos): array
    {
        return $this->ejecutar('SELECT p.id, p.titulo, p.explicacion, p.pedagogico, p.id_autor, p.autor_nombre AS autor,
                p.id_apartado AS apartado, COALESCE(ps.apartado_nombre, a.nombre) AS apartado_nombre,
                ps.id_reunion AS reunion, r.estado AS estado_reunion
            FROM reuniones_puntos p
            LEFT JOIN reuniones_pasos ps ON ps.id_punto = p.id
            LEFT JOIN reuniones r ON r.id = ps.id_reunion
            LEFT JOIN reuniones_apartados a ON a.id = p.id_apartado
            WHERE ' . $condicion . self::filtroPedagogico($verPedagogicos) . '
            ORDER BY COALESCE(ps.apartado_orden, a.orden) IS NULL, a.id_reunion IS NOT NULL,
                COALESCE(ps.apartado_orden, a.orden), a.id, p.id', $parametros)->fetchAll();
    }

    public function puntosDeReunion(int $idReunion, bool $verPedagogicos): array
    {
        return $this->consultarPuntos('ps.id_reunion = ?', [$idReunion], $verPedagogicos);
    }

    public function puntosEnEspera(bool $verPedagogicos): array
    {
        return $this->consultarPuntos('ps.id_punto IS NULL', [], $verPedagogicos);
    }

    // null si no existe o si es pedagógico y quien pregunta no puede verlo.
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
        $this->ejecutar('UPDATE reuniones_puntos SET titulo = ?, explicacion = ?, id_apartado = ?, pedagogico = ? WHERE id = ?',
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
            $this->ejecutar('DELETE FROM reuniones_pasos WHERE id_punto = ? AND id_reunion = ?', [$id, $antes]);
        }
        if ($despues !== null) {
            $this->ejecutar('INSERT INTO reuniones_pasos (id_punto, id_reunion) VALUES (?, ?)', [$id, $despues]);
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
        return $this->ejecutar('SELECT id_usuario, usuario_nombre AS nombre, ira FROM reuniones_asistencia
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
}
