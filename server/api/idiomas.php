<?php

// Idiomas de la aplicación (E-36, parte 2). Sin sesión: la pantalla de acceso lo pide para
// saber en qué idioma pintarse si en ese navegador no se ha usado ninguno todavía.
//   GET  {grupo: "es", disponibles: {"es": "Castellano", …}}
// Solo da el idioma por defecto del grupo y los ficheros que hay: nada de ningún usuario.

require_once __DIR__ . '/comun.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
}
responder(['grupo' => idiomaGrupo(), 'disponibles' => idiomasDisponibles()]);
