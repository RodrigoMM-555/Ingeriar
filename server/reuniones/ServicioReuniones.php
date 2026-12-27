<?php

// Reglas de las reuniones (E-62). Todavía no hay tablas: las crea E-63, junto con el
// repositorio que las lee. Hasta entonces las tres pantallas están vacías.

require_once __DIR__ . '/../data/configuracion.php';

class ServicioReuniones
{
    // Interruptor de Configuración, apagado de fábrica.
    public static function activas(): bool
    {
        return (leerConfiguracion()['reuniones_activas'] ?? false) === true;
    }

    public function reunionActual(): ?array
    {
        return null;
    }

    public function archivoPuntos(): array
    {
        return [];
    }

    public function archivoActas(): array
    {
        return [];
    }
}
