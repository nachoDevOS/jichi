<?php

namespace App\Http\Controllers\Sireb;

use App\Http\Controllers\Controller;
use App\Jobs\AnotarDepositoObservadoJob;
use App\Jobs\VerificarPagoJob;
use App\Models\AprovechamientoPesq;
use App\Models\Carnet;
use App\Models\GuiaMovimiento;
use App\Models\PermisoFaena;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * El webhook de SIREB/Paititi: avisa que una liquidación se pagó, venció, se anuló o que
 * Tesorería observó su pago. No se cree en el aviso: se verifica la firma y se vuelve a
 * CONSULTAR a SIREB (VerificarPagoJob). Ver docs/modulos/PAGO-QR.md y SIREB.md.
 */
class AvisoSirebController extends Controller
{
    /** SIREB rechaza la entrega vieja a los 5 minutos; reintenta hasta 24 h: se recuerda 3 días. */
    private const MAX_ANTIGUEDAD = 300;

    private const DIAS_RECORDADO = 3;

    /** Los que pueden tocar a un trámite YA APROBADO: Tesorería observó su pago, o lo regularizó. */
    private const EVENTOS_DE_LO_COBRADO = ['pago_observado', 'pago_confirmado', 'liquidacion_vencida', 'liquidacion_anulada'];

    public function __invoke(Request $request): JsonResponse
    {
        if (($motivo = $this->motivoDeRechazo($request)) !== null) {
            $firma = (string) $request->header('X-Paititi-Firma');

            // Sin el secreto ni la firma esperada: solo lo que hace falta para saber qué no coincide.
            Log::channel('sireb')->warning("AVISO RECHAZADO: {$motivo}", [
                'entrega' => $request->header('X-Paititi-Entrega'),
                'evento' => $request->header('X-Paititi-Evento'),
                'ip' => $request->ip(),
                'timestamp' => $request->header('X-Paititi-Timestamp'),
                'diferencia_segundos' => ctype_digit((string) $request->header('X-Paititi-Timestamp')) ? time() - (int) $request->header('X-Paititi-Timestamp') : null,
                'firma_recibida' => $firma === '' ? null : mb_substr($firma, 0, 10).'… ('.strlen($firma).' caracteres)',
                'largo_secreto' => strlen((string) config('pescador.sireb.webhook_secreto')),
                'largo_cuerpo' => strlen($request->getContent()),
                'cabeceras' => array_values(array_filter(array_keys($request->headers->all()), fn (string $c): bool => str_starts_with($c, 'x-paititi'))),
                'coincide_con' => $motivo === 'la firma no coincide' ? $this->varianteQueCoincide($request) : null,
            ]);

            return response()->json(['codigo' => 'FIRMA_INVALIDA'], 401);
        }

        $entrega = (string) $request->header('X-Paititi-Entrega');
        $evento = (string) $request->input('evento');
        $liquidacionId = $request->input('liquidacion.id');

        // Un aviso puede llegar más de una vez: el repetido se contesta 200 y no se procesa.
        if ($entrega === '' || Cache::has('aviso-sireb:'.$entrega)) {
            return response()->json(['recibido' => true, 'repetido' => true]);
        }

        // Validado antes de consultar: en PostgreSQL un uuid mal formado es un 500, y SIREB reintentaría 24 h.
        $documento = is_string($liquidacionId) && Str::isUuid($liquidacionId) ? $this->documento($liquidacionId) : null;

        Log::channel('sireb')->info("AVISO {$evento} de la liquidación ".($liquidacionId ?? '—'), [
            'entrega' => $entrega,
            'referencia' => $request->input('liquidacion.referencia_externa'),
            'estado' => $request->input('liquidacion.estado'),
            'tramite' => $documento ? class_basename($documento).' #'.$documento->getKey() : 'no es de El Pescador o no existe',
        ]);

        // SIREB rechazó el depósito antes de aprobarlo: la consulta no lo ve, solo este aviso. Va
        // primero, así la consulta de abajo ya encuentra la marca. Ver DepositoObservadoService.
        if ($documento !== null && $evento === 'pago_rechazado' && is_array($request->input('liquidacion'))) {
            AnotarDepositoObservadoJob::dispatchAfterResponse($documento::class, $documento->getKey(),
                $request->input('liquidacion'), is_string($request->input('ocurrido_en')) ? $request->input('ocurrido_en') : null);
        }

        // Después de responder: SIREB espera 2xx en menos de 10 s. Lo aprobado solo se marca
        // como «pago observado» (o regularizado): no cambia de estado. Ver PagoObservadoService.
        if ($documento !== null && ($documento->estado->estaAbierto() || in_array($evento, self::EVENTOS_DE_LO_COBRADO, true))) {
            VerificarPagoJob::dispatchAfterResponse($documento::class, $documento->getKey());
        }

        // Recién ahora se recuerda: si algo de arriba falló, el reintento de SIREB se procesa.
        Cache::put('aviso-sireb:'.$entrega, true, now()->addDays(self::DIAS_RECORDADO));

        return response()->json(['recibido' => true]);
    }

    /**
     * Null si vale: HMAC-SHA256(secreto, timestamp + "." + cuerpo CRUDO), en tiempo constante,
     * y de menos de 5 minutos. Si no, el motivo, que va al log de Registro SIREB.
     */
    private function motivoDeRechazo(Request $request): ?string
    {
        $secreto = (string) config('pescador.sireb.webhook_secreto');
        $momento = (string) $request->header('X-Paititi-Timestamp');

        return match (true) {
            $secreto === '' => 'sin secreto configurado (SIREB_WEBHOOK_SECRETO)',
            ! ctype_digit($momento) => 'falta X-Paititi-Timestamp o no son segundos',
            abs(time() - (int) $momento) > self::MAX_ANTIGUEDAD => 'aviso de más de 5 minutos (o reloj corrido)',
            ! hash_equals('sha256='.hash_hmac('sha256', $momento.'.'.$request->getContent(), $secreto), (string) $request->header('X-Paititi-Firma')) => 'la firma no coincide',
            default => null,
        };
    }

    /**
     * Con la firma rechazada, con qué variante del contrato sí coincidiría: dice si SIREB
     * firma distinto de lo que documenta, o si el secreto es otro («ninguna»).
     */
    private function varianteQueCoincide(Request $request): string
    {
        $secreto = (string) config('pescador.sireb.webhook_secreto');
        $momento = (string) $request->header('X-Paititi-Timestamp');
        $cuerpo = $request->getContent();
        $firma = (string) $request->header('X-Paititi-Firma');

        $variantes = [
            'hex sin «sha256=»' => hash_hmac('sha256', $momento.'.'.$cuerpo, $secreto),
            'solo el cuerpo, sin timestamp' => 'sha256='.hash_hmac('sha256', $cuerpo, $secreto),
            'base64' => 'sha256='.base64_encode(hash_hmac('sha256', $momento.'.'.$cuerpo, $secreto, true)),
            'secreto con espacios recortados' => 'sha256='.hash_hmac('sha256', $momento.'.'.$cuerpo, trim($secreto)),
            'mayúsculas' => 'sha256='.strtoupper(hash_hmac('sha256', $momento.'.'.$cuerpo, $secreto)),
        ];

        foreach ($variantes as $nombre => $esperada) {
            if (hash_equals($esperada, $firma)) {
                return $nombre;
            }
        }

        return 'ninguna: el secreto de SIREB es otro';
    }

    /** El trámite de esa liquidación: los cuatro documentos guardan su id de SIREB. */
    private function documento(string $liquidacionId): ?Model
    {
        $id = mb_strtolower(trim($liquidacionId));

        foreach ([AprovechamientoPesq::class, Carnet::class, PermisoFaena::class, GuiaMovimiento::class] as $clase) {
            if ($documento = $clase::query()->where('sireb_liquidacion_id', $id)->first()) {
                return $documento;
            }
        }

        return null;
    }
}
