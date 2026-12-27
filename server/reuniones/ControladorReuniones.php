<?php

// Controlador de las reuniones (E-62): petición, permiso y respuesta. Las reglas están en
// ServicioReuniones.

require_once __DIR__ . '/ServicioReuniones.php';

class ControladorReuniones
{
    // Cada acción declara su método HTTP y los permisos que la abren (basta con uno). Lo que no
    // esté aquí, o esté sin permisos, se rechaza con 403.
    //   reunion  GET  la reunión que toca (null si no hay ninguna convocada)
    //   puntos   GET  archivo de puntos, por rondas
    //   actas    GET  archivo de actas, por rondas
    private const ACCIONES = [
        'reunion' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'puntos' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'actas' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
    ];

    public function __construct(private ServicioReuniones $servicio)
    {
    }

    public function atender(string $accion): never
    {
        // Con el interruptor de Configuración apagado no responde a nadie, tampoco al administrador.
        if (!ServicioReuniones::activas()) {
            responder(['error' => texto('errores.reuniones.desactivadas')], 403);
        }
        $definicion = self::ACCIONES[$accion] ?? [];
        exigirPermiso(...($definicion['permisos'] ?? []));
        if ($_SERVER['REQUEST_METHOD'] !== $definicion['metodo']) {
            responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
        }
        responder(match ($accion) {
            'reunion' => ['reunion' => $this->servicio->reunionActual()],
            'puntos' => ['rondas' => $this->servicio->archivoPuntos()],
            'actas' => ['rondas' => $this->servicio->archivoActas()],
        });
    }
}
