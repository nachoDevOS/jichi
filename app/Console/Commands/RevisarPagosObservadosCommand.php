<?php

namespace App\Console\Commands;

use App\Models\AprovechamientoPesq;
use App\Models\Carnet;
use App\Models\GuiaMovimiento;
use App\Models\PermisoFaena;
use App\Services\PagoObservadoService;
use App\Sireb\SirebException;
use App\Sireb\SirebService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * El respaldo del webhook para los pagos que Tesorería observa DESPUÉS de confirmados:
 * busca en el listado de SIREB las liquidaciones no pagadas de los últimos días que en
 * El Pescador ya están aprobadas, y vuelve a mirar las ya marcadas para ver si se regularizaron.
 * Una vez por día, ver routes/console.php y docs/modulos/SIREB.md § Pago observado.
 */
class RevisarPagosObservadosCommand extends Command
{
    protected $signature = 'pescador:revisar-pagos-observados
        {--dias= : Días hacia atrás del listado de SIREB (por defecto, SIREB_DIAS_OBSERVACION)}
        {--maximo=150 : Tope de consultas a SIREB por pasada}';

    protected $description = 'Marca en el panel los trámites aprobados cuyo pago observó Tesorería, y los regularizados';

    private const MINUTOS_MAXIMOS = 8;

    /** @var list<class-string<Model>> */
    private const DOCUMENTOS = [AprovechamientoPesq::class, Carnet::class, PermisoFaena::class, GuiaMovimiento::class];

    private int $consultas = 0;

    private int $maximo = 150;

    private ?Carbon $inicio = null;

    public function handle(SirebService $sireb, PagoObservadoService $observados): int
    {
        $this->maximo = max(1, (int) $this->option('maximo'));
        $this->inicio = now();
        $dias = max(1, (int) ($this->option('dias') ?? config('pescador.sireb.dias_observacion')));
        $desde = now()->subDays($dias)->toDateString();
        $revisados = [];
        $cambios = 0;

        // 1) Lo que SIREB tiene sin pagar y El Pescador ya aprobó: solo pasa si Tesorería observó el pago.
        foreach (PagoObservadoService::ESTADOS_OBSERVADOS as $estado) {
            for ($pagina = 1, $paginas = 1; $pagina <= $paginas; $pagina++) {
                if (! $this->quedaMargen()) {
                    break 2;
                }

                try {
                    $respuesta = $sireb->liquidaciones(['estado' => $estado, 'desde' => $desde], $pagina);
                } catch (SirebException) {
                    $this->warn('SIREB no responde: la pasada se corta y sigue mañana.');

                    return self::SUCCESS;
                }

                $this->consultas++;
                $paginas = $respuesta['total_paginas'];
                // En PostgreSQL un uuid mal formado en el whereIn es un error: se descarta antes.
                $porId = collect($respuesta['data'])
                    ->keyBy(fn (array $l): string => mb_strtolower((string) ($l['id'] ?? '')))
                    ->filter(fn (array $l, string $id): bool => Str::isUuid($id));

                foreach ($this->cerradosDe($porId->keys()->all()) as $documento) {
                    $resultado = $observados->revisar($documento, $porId[mb_strtolower($documento->sireb_liquidacion_id)]);
                    $revisados[$documento::class.':'.$documento->getKey()] = true;
                    $cambios += (int) $this->informar($documento, $resultado);
                }
            }
        }

        // 2) Los ya marcados que no salieron arriba: pudieron volver a pagarse (regularizados).
        foreach (self::DOCUMENTOS as $clase) {
            foreach ($clase::query()->conPagoObservado()->lazyById(100) as $documento) {
                if (isset($revisados[$clase.':'.$documento->getKey()])) {
                    continue;
                }

                if (! $this->quedaMargen()) {
                    break 2;
                }

                $resultado = $observados->revisar($documento);
                $this->consultas++;
                $cambios += (int) $this->informar($documento, $resultado);
            }
        }

        $this->info("Consultas a SIREB: {$this->consultas}. Cambios: {$cambios}.");

        return self::SUCCESS;
    }

    /**
     * Los trámites ya cerrados (aprobados o revocados) de esas liquidaciones.
     *
     * @param  list<string>  $ids
     * @return list<Model>
     */
    private function cerradosDe(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $documentos = [];

        foreach (self::DOCUMENTOS as $clase) {
            foreach ($clase::query()->whereIn('sireb_liquidacion_id', $ids)->get() as $documento) {
                if (! $documento->estado->estaAbierto() && $documento->registradoEnSireb()) {
                    $documentos[] = $documento;
                }
            }
        }

        return $documentos;
    }

    /** SIREB caído o tope de la pasada: no se sigue. */
    private function quedaMargen(): bool
    {
        if (SirebService::sinRespuestaReciente()) {
            $this->warn('SIREB no responde: la pasada se corta y sigue mañana.');

            return false;
        }

        if ($this->consultas >= $this->maximo || $this->inicio->diffInMinutes(now()) >= self::MINUTOS_MAXIMOS) {
            $this->warn("Tope de la pasada ({$this->consultas} consultas): el resto sigue mañana.");

            return false;
        }

        return true;
    }

    /** @param  array{observado: bool, cambio: bool, mensaje: string}  $resultado */
    private function informar(Model $documento, array $resultado): bool
    {
        if ($resultado['cambio']) {
            $this->line(class_basename($documento).' #'.$documento->getKey().': '.$resultado['mensaje']);
        }

        return $resultado['cambio'];
    }
}
