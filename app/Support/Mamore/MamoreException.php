<?php

namespace App\Support\Mamore;

use RuntimeException;

class MamoreException extends RuntimeException
{
    public static function porRespuesta(?string $codigo, int $estado): self
    {
        // El texto de MAMORE puede cambiar e incluir datos internos del sistema.
        return new self(match ($codigo ?? $estado) {
            'credencial_invalida', 'credencial_no_autorizada', 401 => 'MAMORE rechazó la credencial de El Pescador.',
            'origen_requerido', 'origen_no_autorizado' => 'MAMORE no reconoce el origen de El Pescador.',
            'alcance_insuficiente', 403 => 'MAMORE no autorizó la consulta de personal.',
            'limite_excedido', 429 => 'Se alcanzó el límite de consultas de MAMORE. Intente de nuevo en un minuto.',
            'parametros_invalidos' => 'MAMORE rechazó los datos de la búsqueda.',
            default => 'No se pudo consultar MAMORE. Intente de nuevo en unos minutos.',
        });
    }
}
