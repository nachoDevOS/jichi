<?php

namespace App\Http\Controllers\Publico;

use App\Http\Controllers\Controller;
use App\Models\AprovechamientoPesq;
use App\Models\Carnet;
use App\Models\Codigo;
use App\Models\Configuracion;
use App\Models\GuiaMovimiento;
use App\Models\PermisoFaena;
use App\Models\Recibo;
use App\Support\QrVerificacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 *  Verificación pública de documentos — la única pantalla sin sesión
 *
 *  Desde el 22/09/2026 atiende los CINCO documentos que se entregan, no solo el
 *  carnet: el código sale de la tabla `codigos` y de ahí se resuelve qué es.
 */
class VerificacionController extends Controller
{
    /**
     * Largo mínimo aceptado antes de ir a la base.
     */
    private const LARGO_MINIMO = 6;

    public function show(Request $request): Response
    {
        $codigo = $request->route('codigo') ?? $request->query('code');
        $normalizado = is_string($codigo) ? Carnet::normalizarCodigo($codigo) : null;
        $documento = $normalizado === null ? null : $this->buscar($normalizado);

        // La ruta nueva exige ambos códigos aunque hayan borrado la consulta del QR.
        if ($documento !== null && $request->routeIs('verificar.liquidacion')) {
            $liquidacion = $request->query('code');
            if (! is_string($liquidacion) || ! QrVerificacion::coincideLiquidacion($documento, $liquidacion)) {
                $documento = null;
            }
        }

        return Inertia::render('publico/verificar', [
            // Se devuelve lo que se buscó: es lo que la pantalla muestra en el
            // acta de «no encontrado».
            'codigo' => $normalizado,
            'documento' => $documento === null ? null : $this->datosPublicos($documento),

            // null = todavía no se buscó nada (se entró a /verificar a secas).
            // false = se buscó y no apareció. La pantalla dice cosas distintas
            // en cada caso, y con un solo booleano no se podrían distinguir.
            'encontrado' => $normalizado === null ? null : $documento !== null,

            'institucion' => [
                'municipio' => Configuracion::obtener('municipio.nombre'),
                'sistema' => Configuracion::obtener('sistema.nombre', 'El Pescador'),
                'pie_legal' => Configuracion::obtener('documentos.pie_legal'),
            ],
        ]);
    }

    /**
     * El código escrito a mano, cuando el QR no se deja escanear.
     */
    public function buscarPorFormulario(Request $request): RedirectResponse
    {
        $request->merge([
            'codigo' => Carnet::codigoDeTermino((string) $request->input('codigo')),
        ]);

        $validado = $request->validate([
            'codigo' => ['required', 'string', 'alpha_num', 'min:'.self::LARGO_MINIMO, 'max:40'],
        ], [
            'codigo.required' => 'Ingrese el código impreso en el documento.',
            'codigo.min' => 'El código tiene al menos '.self::LARGO_MINIMO.' caracteres.',
            'codigo.alpha_num' => 'El código solo lleva letras y números.',
        ]);

        return redirect()->route('verificar.show', ['code' => $validado['codigo']]);
    }

    /**
     * UNA sola consulta: el código identifica al documento, sea del tipo que
     * sea. Es lo que hace la tabla polimórfica, y por eso el código no lleva
     * prefijo.
     */
    private function buscar(string $codigo): ?Model
    {
        if (strlen($codigo) < self::LARGO_MINIMO) {
            return null;
        }

        $fila = Codigo::query()
            /*
             * `codigable` va con `withTrashed()` —ver App\Models\Codigo—: un
             * documento revocado tiene que contestar «fue revocado», no
             * «no existe».
             */
            ->with('codigable')
            ->where('codigo', $codigo)
            ->first();

        return $fila?->codigable;
    }

    /**
     *  Lo único que se le muestra a un desconocido
     *
     * Misma forma para los cinco: el acta pública dibuja renglones, no campos
     * con nombre propio. Así sumar un documento nuevo no toca React.
     *
     * @return array<string, mixed>
     */
    private function datosPublicos(Model $documento): array
    {
        $beneficiario = $this->titularDe($documento);

        return [
            'tipo' => $this->tipoDe($documento),
            'tipo_etiqueta' => $this->etiquetaDe($documento),

            // En grupos de cuatro, igual que va impreso: es lo que se compara
            // contra el papel que se tiene en la mano.
            'codigo' => $documento->codigo_legible,

            'titular' => $beneficiario?->nombreCompleto,

            // La cédula va ENMASCARADA: solo los últimos tres dígitos.
            'documento_titular' => $this->enmascarar((string) $beneficiario?->ci),

            // Carnet y faena: «Sin efecto» si su autorización fue revocada.
            'estado_etiqueta' => $this->conSinEfecto($documento)
                ? $documento->etiquetaEstado()
                : ($documento->estado?->etiqueta() ?? 'Emitido'),
            'estado_color' => $this->conSinEfecto($documento)
                ? $documento->colorEstado()
                : ($documento->estado?->color() ?? 'neutro'),

            'vigente' => $this->estaVigente($documento),
            'mensaje' => $this->mensaje($documento),
            'renglones' => $this->renglones($documento),
            'vigencia' => $this->vigencia($documento),
        ];
    }

    // Clave corta para que la pantalla elija el ícono; no expone nada interno.
    private function tipoDe(Model $documento): string
    {
        return match (true) {
            $documento instanceof Carnet => 'carnet',
            $documento instanceof AprovechamientoPesq => 'aprovechamiento',
            $documento instanceof PermisoFaena => 'faena',
            $documento instanceof GuiaMovimiento => 'guia',
            default => 'recibo',
        };
    }

    /**
     * El tramo de validez para la barra de la pantalla. Los días se cuentan acá y no en
     * React: una fecha suelta parseada en el navegador corre un día en UTC-4.
     *
     * @return array<string, mixed>|null
     */
    private function vigencia(Model $documento): ?array
    {
        [$desdeEtiqueta, $desde, $hastaEtiqueta, $hasta] = match (true) {
            $documento instanceof Carnet,
            $documento instanceof AprovechamientoPesq => ['Emitido', $documento->fecha_emision, 'Vence', $documento->fecha_vencimiento],
            $documento instanceof PermisoFaena => ['Salida', $documento->fecha_salida, 'Desembarque', $documento->fecha_desembarque],
            $documento instanceof GuiaMovimiento => ['Emitida', $documento->fecha_emision, 'Vence', $documento->fecha_vencimiento],
            default => [null, null, null, null],
        };

        if ($desde === null || $hasta === null) {
            return null;
        }

        $hoy = today();
        $total = max(1, $desde->copy()->startOfDay()->diffInDays($hasta->copy()->startOfDay()));
        $transcurrido = $desde->copy()->startOfDay()->diffInDays($hoy, false);

        return [
            'desde_etiqueta' => $desdeEtiqueta,
            'desde' => $desde->format('d/m/Y'),
            'hasta_etiqueta' => $hastaEtiqueta,
            'hasta' => $hasta->format('d/m/Y'),
            'dias_restantes' => (int) $hoy->diffInDays($hasta->copy()->startOfDay(), false),
            'avance' => (int) round(min(100, max(0, $transcurrido / $total * 100))),
        ];
    }

    /**
     * Qué documento es, dicho para alguien de afuera.
     */
    private function etiquetaDe(Model $documento): string
    {
        return match (true) {
            $documento instanceof Carnet => 'Carnet de '.$documento->tipo_actor->etiqueta(),
            $documento instanceof AprovechamientoPesq => 'Autorización de Aprovechamiento Pesquero',
            $documento instanceof PermisoFaena => 'Permiso de Faena',
            $documento instanceof GuiaMovimiento => 'Guía Única de Transporte',
            $documento instanceof Recibo => 'Recibo Oficial',
            default => 'Documento',
        };
    }

    /**
     * De quién es. La faena y la guía cuelgan del carnet, no del beneficiario.
     */
    private function titularDe(Model $documento): mixed
    {
        return match (true) {
            $documento instanceof PermisoFaena,
            $documento instanceof GuiaMovimiento => $documento->carnet?->beneficiario,
            default => $documento->beneficiario ?? null,
        };
    }

    /**
     * ¿Habilita algo HOY?
     *
     * Se pregunta al modelo y no al estado guardado: `vencido` lo escribe un
     * comando que corre una vez al día, así que la columna puede mentir.
     */
    private function estaVigente(Model $documento): bool
    {
        return match (true) {
            $documento instanceof Carnet,
            $documento instanceof AprovechamientoPesq,
            $documento instanceof PermisoFaena,
            $documento instanceof GuiaMovimiento => $documento->estaVigente(),

            // El recibo no habilita nada: es el comprobante de que se cobró, y
            // eso no vence.
            default => true,
        };
    }

    /** Los tres documentos que pueden quedar «sin efecto» sin cambiar su estado guardado. */
    private function conSinEfecto(Model $documento): bool
    {
        return $documento instanceof Carnet
            || $documento instanceof PermisoFaena
            || $documento instanceof GuiaMovimiento;
    }

    /**
     * La frase que lee el inspector.
     */
    private function mensaje(Model $documento): string
    {
        $que = $this->etiquetaDe($documento);

        if ($documento instanceof Recibo) {
            return "Este {$que} fue emitido por la Gobernación del Beni y consta en el registro electrónico.";
        }

        if ($this->estaVigente($documento)) {
            return "Documento auténtico y vigente: {$que} emitido por la Gobernación del Beni.";
        }

        // Sin efecto: aprobado, pero su autorización fue revocada o su titular no tiene carnet vigente.
        if ($this->conSinEfecto($documento) && ($porque = $documento->motivoSinEfecto()) !== null) {
            return "Este documento existe en el registro, pero NO está vigente: {$porque} No habilita ninguna actividad.";
        }

        return 'Este documento existe en el registro, pero NO está vigente: figura como '.
            mb_strtolower((string) $documento->estado?->etiqueta()).'. No habilita ninguna actividad.';
    }

    /**
     * Los renglones del acta, distintos para cada documento.
     *
     * Criterio para sumar uno: **que el inspector pueda contrastarlo contra el
     * papel que tiene en la mano**. Nada de ids internos ni de datos
     * personales completos. Ver la regla 3 de CLAUDE.md.
     *
     * @return array<int, array<string, mixed>>
     */
    private function renglones(Model $documento): array
    {
        $vigente = $this->estaVigente($documento);

        $renglones = match (true) {
            $documento instanceof Carnet => [
                $this->renglon('Actividad', $vigente ? $documento->tipo_actor->etiqueta() : null),
                $this->renglon('Registro', $documento->registro_legible),
                $this->renglon('Gestión', $documento->gestion),
                $this->renglon('Cupo autorizado', $vigente && $documento->cupoImpreso()
                    ? $documento->cupoImpreso().' kg' : null),
            ],

            $documento instanceof AprovechamientoPesq => [
                $this->renglon('Volumen autorizado', $documento->volumen_total_kg.' kg'),
            ],

            $documento instanceof PermisoFaena => [
                $this->renglon('Nº de faena', $documento->numero_legible, true),
                $this->renglon('Kilos autorizados', $documento->kilos_extraidos.' kg'),
            ],

            $documento instanceof GuiaMovimiento => [
                $this->renglon('Nº de guía', $documento->numero_legible, true),
                $this->renglon('Origen', $documento->origen),
                $this->renglon('Destino', $documento->destino),
                $this->renglon('Peso amparado', $documento->peso_total_kg.' kg'),
                $this->renglon('Válida hasta', $documento->fecha_vencimiento?->format('d/m/Y H:i')),
            ],

            $documento instanceof Recibo => [
                $this->renglon('Nº de recibo', $documento->numero_recibo, true),
                $this->renglon('Concepto', $documento->concepto),
                $this->renglon('Emitido', $documento->created_at?->format('d/m/Y')),
            ],

            default => [],
        };
        $renglones[] = $this->renglon('Liquidación SIREB', QrVerificacion::liquidacion($documento), true);

        return array_values(array_filter($renglones));
    }

    /**
     * Un renglón, o null si no hay qué mostrar — el `array_filter` lo saca.
     *
     * @return array<string, mixed>|null
     */
    private function renglon(string $etiqueta, mixed $valor, bool $mono = false): ?array
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return ['etiqueta' => $etiqueta, 'valor' => (string) $valor, 'mono' => $mono];
    }

    private function enmascarar(string $ci): string
    {
        $visibles = 3;

        return str_repeat('•', max(0, mb_strlen($ci) - $visibles)).mb_substr($ci, -$visibles);
    }
}
