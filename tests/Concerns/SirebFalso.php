<?php

namespace Tests\Concerns;

use App\Enums\ConceptoArancel;
use App\Models\ArancelSireb;
use App\Models\ArancelTarifa;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * SIREB e Ibare en memoria: catálogo de la guía y de la faena, liquidaciones que
 * se registran, se listan, se consultan, se anulan y se observan. Nada sale a la red.
 */
trait SirebFalso
{
    protected const SERVICIO_GUIA = '01a0f4e4-120d-7095-bea1-17b44b338d62';

    protected const SERVICIO_FAENA = '01a0f40b-baf6-7191-adaa-d72a61f9caf6';

    protected const TARIFA_SURUBI = '01a0f4e4-0000-7000-8000-000000000001';

    protected const TARIFA_FAENA = '01a0f4b2-28a9-70c8-9912-a1fc6109d441';

    protected const SERVICIO_CARNET = '01a0f40b-0000-7000-8000-00000000ca01';

    protected const TARIFA_CARNET_PESCADOR = '01a0f40b-0000-7000-8000-00000000ca02';

    /** La escala de la autorización: SIREB no la usa en simularSireb(); la fila de Aranceles la crea la prueba que la necesita. */
    protected const SERVICIO_AUTORIZACION = '01a0f40b-0000-7000-8000-00000000a001';

    protected const TARIFA_ESCALA_1000 = '01a0f40b-0000-7000-8000-00000000a002';

    protected const BANCO_GANADERO = '01a0f40b-0000-7000-8000-00000000b001';

    protected const BANCO_UNION = '01a0f40b-0000-7000-8000-00000000b002';

    protected const BANCO_INACTIVO = '01a0f40b-0000-7000-8000-00000000b003';

    /** Null simula una caída de las consultas de bancos, sin afectar las liquidaciones. */
    protected ?array $bancosSireb = [
        self::BANCO_GANADERO => ['nombre' => 'Banco Ganadero', 'estado' => 'activo'],
        self::BANCO_UNION => ['nombre' => 'Banco Unión', 'estado' => 'activo'],
        self::BANCO_INACTIVO => ['nombre' => 'Banco de baja', 'estado' => 'inactivo'],
    ];

    protected bool $inactivarBancoTrasConsulta = false;

    /** @var array<string, array<string, mixed>> Las liquidaciones de SIREB, por id. */
    protected array $liquidaciones = [];

    /** false: el entorno no cobra por QR (hoy, Paititi): `503 PAGO_QR_NO_DISPONIBLE`. */
    protected bool $qrDisponible = true;

    /** true: el QR es de prueba y se puede simular su pago (test.sireb). */
    protected bool $qrSimulado = true;

    /** Cuántas veces se pidió pagar un QR de prueba. */
    protected int $simulacionesDePago = 0;

    /** Cuántas veces se pidió el listado `GET /liquidaciones`. */
    protected int $listadosPedidos = 0;

    /** @var list<array<string, mixed>> Lo que llegó a `POST …/pago-manual`: campos y nombres de archivo. */
    protected array $pagosCargados = [];

    protected function simularSireb(): void
    {
        Http::preventStrayRequests();

        ArancelSireb::query()->create(['nombre' => 'Guía de transporte', 'concepto' => ConceptoArancel::Guia->value, 'servicio_sireb' => self::SERVICIO_GUIA]);
        ArancelSireb::query()->create(['nombre' => 'Permiso de faena', 'concepto' => ConceptoArancel::Faena->value, 'servicio_sireb' => self::SERVICIO_FAENA]);
        $carnet = ArancelSireb::query()->create(['nombre' => 'Carnet', 'concepto' => ConceptoArancel::Carnet->value, 'servicio_sireb' => self::SERVICIO_CARNET]);
        ArancelTarifa::query()->create(['arancel_id' => $carnet->id, 'etiqueta' => 'Carnet de pescador', 'clave' => 'pescador', 'sireb_tarifa_id' => self::TARIFA_CARNET_PESCADOR]);

        $tarifas = [
            self::TARIFA_SURUBI => ['id' => self::TARIFA_SURUBI, 'etiqueta' => 'Surubí', 'monto' => 0.5, 'estado' => 'activo'],
            self::TARIFA_FAENA => ['id' => self::TARIFA_FAENA, 'etiqueta' => 'Permiso de faena', 'monto' => 15, 'estado' => 'activo'],
            self::TARIFA_CARNET_PESCADOR => ['id' => self::TARIFA_CARNET_PESCADOR, 'etiqueta' => 'Carnet de pescador', 'monto' => 15, 'estado' => 'activo'],
            self::TARIFA_ESCALA_1000 => ['id' => self::TARIFA_ESCALA_1000, 'etiqueta' => '801 kg hasta 1000 kg', 'monto' => 660, 'estado' => 'activo', 'rango_hasta' => 1000],
        ];
        $servicios = [
            ['id' => self::SERVICIO_GUIA, 'codigo' => 'g', 'nombre' => 'Productos Guia', 'estado' => 'activo', 'tarifas' => [$tarifas[self::TARIFA_SURUBI]]],
            ['id' => self::SERVICIO_FAENA, 'codigo' => 'a', 'nombre' => 'Aranceles', 'estado' => 'activo', 'tarifas' => [$tarifas[self::TARIFA_FAENA]]],
            ['id' => self::SERVICIO_CARNET, 'codigo' => 'c', 'nombre' => 'Carnets', 'estado' => 'activo', 'tarifas' => [$tarifas[self::TARIFA_CARNET_PESCADOR]]],
            ['id' => self::SERVICIO_AUTORIZACION, 'codigo' => 'au', 'nombre' => 'Autorización', 'estado' => 'activo', 'tarifas' => [$tarifas[self::TARIFA_ESCALA_1000]]],
        ];

        Http::fake(function (Request $request) use ($tarifas, $servicios) {
            $url = $request->url();
            $ruta = parse_url($url, PHP_URL_PATH);

            if (str_ends_with($ruta, '/oauth/token')) {
                return Http::response(['access_token' => 'token-de-prueba', 'expires_in' => 600]);
            }

            if (preg_match('#/catalogo/servicios/[^/]+/tarifas/([^/]+)$#', $ruta, $m)) {
                return isset($tarifas[$m[1]]) ? Http::response(['data' => $tarifas[$m[1]]]) : Http::response([], 404);
            }

            if (str_ends_with($ruta, '/catalogo/servicios')) {
                return Http::response(['data' => $servicios, 'meta' => ['total_paginas' => 1]]);
            }

            if ($request->method() === 'GET' && preg_match('#/entidades-bancarias(?:/([^/]+))?$#', $ruta, $m)) {
                return $this->bancosFalsos($m[1] ?? null);
            }

            if ($request->method() === 'GET' && str_ends_with($ruta, '/liquidaciones')) {
                return $this->listadoFalso($request->data());
            }

            if ($request->method() === 'POST' && str_ends_with($ruta, '/liquidaciones')) {
                $id = (string) Str::uuid();
                $monto = collect($request->data()['items'] ?? [])->sum(fn ($i) => ($tarifas[$i['tarifa_id']]['monto'] ?? 0) * $i['cantidad']);
                $this->liquidaciones[$id] = ['id' => $id, 'codigo_publico' => 'PAGO-'.count($this->liquidaciones),
                    'monto' => number_format($monto, 2, '.', ''), 'estado' => 'pendiente', 'pago' => null];

                return Http::response(['data' => $this->liquidaciones[$id]], 201);
            }

            if (preg_match('#/liquidaciones/([^/]+)/qr$#', $ruta, $m)) {
                return $this->qrFalso($m[1]);
            }

            if (preg_match('#/liquidaciones/([^/]+)/qr/simular-pago$#', $ruta, $m)) {
                return $this->simularPagoFalso($m[1], (string) ($request->data()['transaccion_id'] ?? ''));
            }

            if (preg_match('#/liquidaciones/([^/]+)/pago-manual$#', $ruta, $m)) {
                return $this->pagoManualFalso($m[1], $request);
            }

            if (preg_match('#/liquidaciones/([^/]+)/anular$#', $ruta, $m)) {
                // Como SIREB: una liquidación ya pagada no se anula (27/11/2026).
                if (($this->liquidaciones[$m[1]]['estado'] ?? null) === 'pagada') {
                    return Http::response(['codigo' => 'LIQUIDACION_PAGADA', 'mensaje' => 'La liquidación ya está pagada.'], 422);
                }

                $this->liquidaciones[$m[1]]['estado'] = 'anulada';

                return Http::response(['data' => $this->liquidaciones[$m[1]]]);
            }

            if (preg_match('#/liquidaciones/([^/]+)$#', $ruta, $m)) {
                return isset($this->liquidaciones[$m[1]]) ? Http::response(['data' => $this->liquidaciones[$m[1]]]) : Http::response([], 404);
            }

            return Http::response(['error' => "Ruta no simulada: {$request->method()} {$url}"], 500);
        });
    }

    private function bancosFalsos(?string $id)
    {
        if ($this->bancosSireb === null) {
            return Http::response([], 503);
        }

        if ($id === null) {
            $activos = collect($this->bancosSireb)->where('estado', 'activo')->sortBy('nombre')
                ->map(fn (array $banco, string $id) => ['id' => $id, ...$banco])->values();

            return Http::response(['data' => $activos]);
        }

        $banco = $this->bancosSireb[$id] ?? null;
        if ($banco === null) {
            return Http::response(['codigo' => 'ENTIDAD_BANCARIA_NO_ENCONTRADO'], 404);
        }

        if ($this->inactivarBancoTrasConsulta) {
            $this->bancosSireb[$id]['estado'] = 'inactivo';
        }

        return Http::response(['data' => ['id' => $id, ...$banco]]);
    }

    /**
     * `POST …/pago-manual` como desde HU-104 (03/12/2026): multipart con `archivos[]` obligatorio,
     * un pago por liquidación, la boleta no se repite y una vencida solo con depósito hasta su vencimiento.
     */
    private function pagoManualFalso(string $id, Request $request)
    {
        $partes = collect($request->isMultipart() ? $request->data() : []);
        $campo = fn (string $nombre) => $partes->firstWhere('name', $nombre)['contents'] ?? null;
        $archivos = $partes->where('name', 'archivos[]')->pluck('filename')->values()->all();
        $liquidacion = $this->liquidaciones[$id] ?? null;
        $boleta = (string) $campo('numero_boleta');
        $bancoId = $campo('entidad_bancaria_id');
        $banco = $this->bancosSireb[$bancoId] ?? null;
        $error = fn (string $codigo, array $detalles = []) => Http::response(['codigo' => $codigo, 'mensaje' => $codigo, 'detalles' => $detalles], 422);

        $this->pagosCargados[] = ['liquidacion' => $id, 'numero_boleta' => $boleta,
            ...$partes->whereIn('name', ['entidad_bancaria_id', 'entidad_bancaria'])->pluck('contents', 'name')->all(),
            'fecha_deposito' => $campo('fecha_deposito'), 'archivos' => $archivos, 'multipart' => $request->isMultipart()];

        if ($liquidacion === null) {
            return Http::response([], 404);
        }

        $vence = isset($liquidacion['fecha_vencimiento']) ? Carbon::parse($liquidacion['fecha_vencimiento'])->timezone('America/La_Paz')->toDateString() : null;

        return match (true) {
            ! $request->isMultipart() || $archivos === [] => $error('SOLICITUD_INVALIDA'),
            blank($bancoId) && blank($campo('entidad_bancaria')) => $error('SOLICITUD_INVALIDA'),
            $bancoId !== null && ($banco['estado'] ?? null) !== 'activo' => $error('SOLICITUD_INVALIDA', [
                'entidad_bancaria_id' => ['La entidad bancaria no está habilitada.'],
            ]),
            $liquidacion['pago'] !== null => $error('PAGO_YA_EXISTE'),
            collect($this->liquidaciones)->contains(fn ($l) => ($l['pago']['numero_boleta'] ?? null) === $boleta) => $error('BOLETA_REPETIDA'),
            $liquidacion['estado'] === 'vencida' && ($vence === null || $campo('fecha_deposito') > $vence),
            ! in_array($liquidacion['estado'], ['pendiente', 'vencida'], true) => $error('LIQUIDACION_NO_PAGABLE'),
            default => Http::response(['data' => $this->liquidaciones[$id]['pago'] = [
                'id' => (string) Str::uuid(), 'tipo_pago' => 'manual', 'monto_pagado' => $liquidacion['monto'], 'estado' => 'pendiente',
                'fecha_pago' => now()->toIso8601String(), 'numero_boleta' => $boleta,
                'entidad_bancaria' => $banco['nombre'] ?? $campo('entidad_bancaria'), 'entidad_bancaria_id' => $bancoId,
                'fecha_deposito' => $campo('fecha_deposito'), 'fecha_validacion' => null, 'medio' => null, 'transaccion_id' => null, 'simulado' => false,
            ]], 201),
        };
    }

    /** `GET /liquidaciones?estado=&pagina=&por_pagina=`, paginado como SIREB. El filtro `desde` no se simula. */
    private function listadoFalso(array $filtros)
    {
        $this->listadosPedidos++;
        $porPagina = min(100, (int) ($filtros['por_pagina'] ?? 20));
        $pagina = max(1, (int) ($filtros['pagina'] ?? 1));
        $todas = array_values(array_filter(
            $this->liquidaciones,
            fn (array $l): bool => ! isset($filtros['estado']) || $l['estado'] === $filtros['estado'],
        ));

        return Http::response([
            'data' => array_slice($todas, ($pagina - 1) * $porPagina, $porPagina),
            'meta' => ['pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => count($todas),
                'total_paginas' => max(1, (int) ceil(count($todas) / $porPagina))],
        ]);
    }

    /** Lo que hace la pasarela o un encargado de SIREB al confirmar un pago: la liquidación queda pagada. */
    protected function confirmarPagoEnSireb(string $id, ?string $boleta = null, ?string $banco = null): void
    {
        $pago = $this->liquidaciones[$id]['pago'] ?? [];
        $this->liquidaciones[$id]['estado'] = 'pagada';
        $this->liquidaciones[$id]['pago'] = [
            'tipo_pago' => 'manual', 'monto_pagado' => $this->liquidaciones[$id]['monto'], 'estado' => 'confirmado',
            'fecha_pago' => now()->toIso8601String(), 'numero_boleta' => $boleta ?? $pago['numero_boleta'] ?? '88123',
            'entidad_bancaria' => $banco ?? $pago['entidad_bancaria'] ?? 'Banco Unión', 'entidad_bancaria_id' => $pago['entidad_bancaria_id'] ?? null,
            'fecha_deposito' => $pago['fecha_deposito'] ?? now()->toDateString(), 'fecha_validacion' => now()->toIso8601String(),
            'medio' => 'deposito', 'transaccion_id' => null, 'simulado' => false,
        ];
    }

    /**
     * Tesorería observa un pago ya confirmado (`pago_observado`): la liquidación vuelve a
     * `pendiente` y `GET /liquidaciones/{id}` ya no trae el pago (solo muestra pendientes y confirmados).
     */
    protected function observarPagoEnSireb(string $id): void
    {
        $this->liquidaciones[$id]['estado'] = 'pendiente';
        $this->liquidaciones[$id]['pago'] = null;
    }

    /** `POST /liquidaciones/{id}/qr` como lo contesta SIREB: el mismo QR mientras siga vigente. */
    private function qrFalso(string $id)
    {
        if (! $this->qrDisponible) {
            return Http::response(['codigo' => 'PAGO_QR_NO_DISPONIBLE', 'mensaje' => 'El pago por QR todavía no está disponible.'], 503);
        }

        $liquidacion = $this->liquidaciones[$id] ?? null;

        if ($liquidacion === null) {
            return Http::response(['codigo' => 'LIQUIDACION_NO_ENCONTRADO'], 404);
        }

        if ($liquidacion['estado'] !== 'pendiente') {
            return Http::response(['codigo' => 'LIQUIDACION_NO_PAGABLE'], 422);
        }

        if ($liquidacion['pago'] !== null) {
            return Http::response(['codigo' => 'PAGO_YA_EXISTE'], 422);
        }

        $nuevo = ! isset($liquidacion['qr']);
        $this->liquidaciones[$id]['qr'] ??= [
            'transaccion_id' => 'SIM-'.Str::upper(Str::random(12)),
            'codigo_publico' => $liquidacion['codigo_publico'],
            'monto' => $liquidacion['monto'],
            'imagen' => base64_encode('png-de-prueba'),
            'contenido' => $this->qrSimulado ? 'SIMULACION-NO-PAGAR' : 'qr-real',
            'vence_en' => now()->addMinutes(30)->toIso8601String(),
            'simulado' => $this->qrSimulado,
        ];

        return Http::response(['data' => $this->liquidaciones[$id]['qr']], $nuevo ? 201 : 200);
    }

    /** `POST /liquidaciones/{id}/qr/simular-pago`: deja la liquidación pagada con un pago QR de prueba. */
    private function simularPagoFalso(string $id, string $transaccionId)
    {
        $this->simulacionesDePago++;

        if (! $this->qrSimulado) {
            return Http::response(['codigo' => 'QR_SIMULADO_DESHABILITADO'], 404);
        }

        $liquidacion = $this->liquidaciones[$id] ?? null;

        if (($liquidacion['qr']['transaccion_id'] ?? null) !== $transaccionId) {
            return Http::response(['codigo' => 'QR_INVALIDO'], 422);
        }

        if ($liquidacion['estado'] !== 'pendiente') {
            return Http::response(['codigo' => 'LIQUIDACION_NO_PAGABLE'], 422);
        }

        $this->liquidaciones[$id]['estado'] = 'pagada';
        $this->liquidaciones[$id]['pago'] = [
            'tipo_pago' => 'electronico', 'monto_pagado' => $liquidacion['monto'], 'estado' => 'confirmado',
            'fecha_pago' => now()->toIso8601String(), 'numero_boleta' => null, 'entidad_bancaria' => null, 'entidad_bancaria_id' => null,
            'fecha_deposito' => null, 'fecha_validacion' => now()->toIso8601String(),
            'medio' => 'QR', 'transaccion_id' => $transaccionId, 'simulado' => true,
        ];

        return Http::response(['data' => $this->liquidaciones[$id]], 201);
    }
}
