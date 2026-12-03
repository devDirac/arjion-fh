<?php

namespace App\Exceptions;

use Exception;

/**
 * Regla de negocio no cumplida (ej. porcentajes que suman más de 100, ciclo en la jerarquía).
 * Los controladores la convierten en respuesta 422 con el mensaje tal cual.
 */
class ReglaNegocioException extends Exception
{
    public function __construct(string $message, private array $detalle = [])
    {
        parent::__construct($message, 422);
    }

    public function detalle(): array
    {
        return $this->detalle;
    }
}
