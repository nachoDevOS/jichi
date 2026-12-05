<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Una regla de los catálogos de Territorio dijo que no.
 */
class TerritorioInvalidoException extends RuntimeException
{
    public static function conHijos(string $nombre, int $cantidad, string $etiqueta): self
    {
        return new self("«{$nombre}» tiene {$cantidad} {$etiqueta} registrados: no se elimina, se desactiva.");
    }

    public static function padreNoDisponible(string $etiqueta): self
    {
        return new self("{$etiqueta} elegido ya no está disponible: lo dieron de baja. Elija otro.");
    }
}
