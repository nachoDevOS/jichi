<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Una regla del catálogo de tipos de embarcación dijo que no.
 */
class TipoEmbarcacionInvalidoException extends RuntimeException
{
    public static function enUso(string $nombre): self
    {
        return new self("«{$nombre}» ya figura en autorizaciones registradas: no se elimina, se desactiva.");
    }
}
