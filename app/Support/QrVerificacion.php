<?php

namespace App\Support;

use App\Models\Recibo;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/** Verificación de los cinco documentos y del recibo digital de BeniDigital. */
class QrVerificacion
{
    /**
     * Null si el documento todavía no tiene código: el papel sale sin el bloque.
     *
     * @return array{qr: string, codigo: string, url: string, liquidacion: ?string}|null
     */
    public static function de(Model $documento): ?array
    {
        $codigo = $documento->codigo?->codigo;

        if ($codigo === null) {
            return null;
        }

        $liquidacion = self::liquidacion($documento);
        $url = self::url($codigo, $liquidacion);

        return [
            'qr' => self::png($url),
            'codigo' => (string) $documento->codigo_legible,
            'url' => $url,
            'liquidacion' => $liquidacion,
        ];
    }

    /** El recibo tiene código propio, pero la liquidación es la del trámite pagado. */
    public static function liquidacion(Model $documento): ?string
    {
        $tramite = $documento instanceof Recibo ? $documento->recibible : $documento;

        return $tramite?->sireb_codigo_publico;
    }

    private static function normalizarLiquidacion(string $liquidacion): string
    {
        return strtoupper(str_replace('-', '', $liquidacion));
    }

    public static function coincideLiquidacion(Model $documento, string $liquidacion): bool
    {
        $liquidacion = self::normalizarLiquidacion($liquidacion);
        if (! preg_match('/^[0-9A-Z]{11}$/D', $liquidacion)) {
            return false;
        }

        $registrada = self::liquidacion($documento);

        return $registrada !== null && self::normalizarLiquidacion($registrada) === $liquidacion;
    }

    public static function url(string $codigo, ?string $liquidacion = null): string
    {
        // El operador puede entrar por una IP local. El papel siempre lleva el dominio público.
        $dominio = rtrim((string) config('app.url'), '/');
        $codigo = strtoupper(str_replace('-', '', $codigo));

        return $liquidacion === null
            ? $dominio.'/verificar?code='.$codigo
            : $dominio.'/'.$codigo.'/verificar?code='.self::normalizarLiquidacion($liquidacion);
    }

    /**
     * El PNG como data URI, o vacío si no se pudo dibujar.
     */
    private static function png(string $url): string
    {
        try {
            return CodigoQr::dataUri($url);
        } catch (Throwable) {
            // Sin QR el documento sale igual y el código escrito sigue
            // sirviendo para verificarlo. Es preferible a dejar a ventanilla
            // sin imprimir.
            return '';
        }
    }
}
