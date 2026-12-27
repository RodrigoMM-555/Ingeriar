<?php

// Error de validación o de permiso de las reuniones, con su código HTTP. El controlador lo
// convierte en la respuesta. $datos (E-65) va también en ella: con un 409 por editar a la vez,
// lo que hay guardado, para enseñar los dos textos.
class ErrorReunion extends RuntimeException
{
    public function __construct(string $clave, int $codigo = 400, public readonly array $datos = [], array $variables = [])
    {
        parent::__construct(texto('errores.reuniones.' . $clave, $variables), $codigo);
    }
}
