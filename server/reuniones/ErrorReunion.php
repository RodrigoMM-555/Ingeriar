<?php

// Error de validación o de permiso de las reuniones, con su código HTTP. El controlador lo
// convierte en la respuesta.
class ErrorReunion extends RuntimeException
{
    public function __construct(string $clave, int $codigo = 400)
    {
        parent::__construct(texto('errores.reuniones.' . $clave), $codigo);
    }
}
