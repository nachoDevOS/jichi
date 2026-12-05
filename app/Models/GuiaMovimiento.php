<?php

namespace App\Models;

use App\Enums\EstadoGuia;
use App\Enums\MedioTransporte;
use App\Enums\OrigenTramite;
use App\Enums\TipoActor;
use App\Enums\TipoTransporte;
use App\Enums\TramiteConVigencia;
use App\Services\CorrelativoService;
use App\Support\Vigencia;
use App\Traits\Auditable;
use App\Traits\Codificable;
use App\Traits\ConDocumentoEmitido;
use App\Traits\LiquidableSireb;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * El amparo de UN traslado de producto pesquero.
 */
#[Fillable([
    'carnet_id',
    'asociacion_id',
    'aprovechamiento_id',
    'nro',
    'monto',
    'origen_departamento_id',
    'origen_provincia_id',
    'origen_municipio_id',
    'origen_localidad_id',
    'destino_departamento_id',
    'destino_provincia_id',
    'destino_municipio_id',
    'destino_localidad_id',
    'origen',
    'origen_departamento',
    'origen_provincia',
    'origen_municipio',
    'origen_localidad',
    'destino',
    'destino_departamento',
    'destino_provincia',
    'destino_municipio',
    'destino_localidad',
    'medio_transporte',
    'tipo_transporte',
    'transporte_nombre',
    'transporte_placa',
    'transporte_capacidad_kg',
    'peso_total_kg',
    'es_piscicultura',
    'observaciones',
    'estado',
    'fecha_solicitud',
    'fecha_emision',
    'fecha_vencimiento',
    'origen_tramite',
])]
class GuiaMovimiento extends Model
{
    use Auditable, Codificable, ConDocumentoEmitido, LiquidableSireb, SoftDeletes;

    /** El historial ya es el registro de cada liquidación: no se copia a `auditorias`. */
    protected $noAuditable = ['sireb_historial'];

    protected $table = 'guias_movimiento';

    /** Lo que se descuenta al producto de criadero. 0.50 = la mitad del arancel. */
    public const DESCUENTO_PISCICULTURA = 0.50;

    /** La serie del correlativo global del talonario. Ver CorrelativoService. */
    public const SERIE = 'GUIA-TRANSPORTE';

    /** Ver Asociacion::$attributes: los defaults de la base no llegan al create(). */
    protected $attributes = [
        'peso_total_kg' => 0,
        'monto' => 0,
        'es_piscicultura' => false,
        'estado' => EstadoGuia::Pendiente->value,
    ];

    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'peso_total_kg' => 'decimal:2',
            'transporte_capacidad_kg' => 'decimal:2',
            'es_piscicultura' => 'boolean',
            'estado' => EstadoGuia::class,
            'origen_tramite' => OrigenTramite::class,
            'medio_transporte' => MedioTransporte::class,
            'tipo_transporte' => TipoTransporte::class,
            'fecha_solicitud' => 'date',
            'fecha_emision' => 'datetime',
            'fecha_vencimiento' => 'datetime',
        ];
    }

    //  Relaciones

    /** El carnet de comercializador que la ampara. Es su ÚNICA clave hacia la persona. */
    public function carnet(): BelongsTo
    {
        return $this->belongsTo(Carnet::class, 'carnet_id');
    }

    /**
     * El aval impreso. Se COPIA al emitir y no se lee del carnet cada vez: un
     * cambio de gremio posterior no puede reescribir el papel entregado.
     */
    public function asociacion(): BelongsTo
    {
        return $this->belongsTo(Asociacion::class);
    }

    /** De qué autorización sale el pescado (la del pescador que vende). Null si es de criadero. */
    public function aprovechamiento(): BelongsTo
    {
        return $this->belongsTo(AprovechamientoPesq::class, 'aprovechamiento_id');
    }

    /** Los renglones del cuadro D. */
    public function detalles(): HasMany
    {
        return $this->hasMany(GuiaDetalle::class, 'guia_movimiento_id');
    }

    /**
     * Quien comercializa, alcanzado A TRAVÉS del carnet.
     *
     * No es una relación: la guía no guarda un beneficiario suelto. Quien lo
     * use en un listado carga `carnet.beneficiario` en el `with()`, o son dos
     * consultas por fila.
     */
    public function comercializador(): ?Beneficiario
    {
        return $this->carnet?->beneficiario;
    }

    /**
     * El titular, con el mismo nombre de columna que el carnet y el cupo.
     *
     * Ver PermisoFaena::beneficiarioId(): el accesor deja a la guía hablando
     * el mismo idioma que el carnet sin duplicar la clave en la tabla.
     */
    protected function beneficiarioId(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->carnet?->beneficiario_id);
    }

    //  Lectura

    /** «Trinidad → Santa Cruz», como se lee de un vistazo en el listado. */
    protected function ruta(): Attribute
    {
        return Attribute::get(fn (): string => $this->origen.' → '.$this->destino);
    }

    /** Cómo se lee en un listado: «Guía N° 000308», los seis dígitos del papel. */
    protected function etiqueta(): Attribute
    {
        return Attribute::get(fn (): string => 'Guía N° '.$this->numeroLegible);
    }

    /** El correlativo con el relleno del talonario: 000308. */
    protected function numeroLegible(): Attribute
    {
        return Attribute::get(
            fn (): string => CorrelativoService::rellenar($this->nro),
        );
    }

    //  El circuito: cobrar, presentar y firmar

    /**
     *  El único lugar donde vive el descuento de piscicultura
     */
    public function factorArancel(): float
    {
        return $this->es_piscicultura ? 1.0 - self::DESCUENTO_PISCICULTURA : 1.0;
    }

    /**
     * Lo que se cobra sobre un importe, con el descuento ya aplicado. El importe
     * es el total del cuadro D: kilos × precio del catálogo, fila por fila.
     */
    public function arancelCalculado(float $importeTotal): float
    {
        return round($importeTotal * $this->factorArancel(), 2);
    }

    public function titularSireb(): Beneficiario
    {
        return $this->carnet->beneficiario;
    }

    /** Un ítem por renglón del cuadro D: la tarifa por kilo del producto, por sus kilos. */
    public function itemsSireb(): array
    {
        return $this->detalles
            ->map(fn (GuiaDetalle $d): array => ['tarifa_id' => $d->sireb_tarifa_id, 'cantidad' => (float) $d->cantidad_kg])
            ->values()
            ->all();
    }

    /** Para `sireb_historial`: cada renglón con su producto y su precio por kilo. */
    public function itemsHistorialSireb(): array
    {
        return $this->detalles
            ->map(fn (GuiaDetalle $d): array => [
                'producto' => $d->especie,
                'tarifa_id' => $d->sireb_tarifa_id,
                'cantidad' => (float) $d->cantidad_kg,
                'precio' => (float) $d->precio_kg,
            ])
            ->values()
            ->all();
    }

    /**
     * Lo que se cobra por ESTA guía. Sale de la
     * COLUMNA, calculada al emitir: cambiar el catálogo no mueve un papel entregado.
     */
    public function montoACobrar(): float
    {
        return (float) $this->monto;
    }

    /** ¿Se pueden corregir sus datos? Solo pendiente. */
    public function puedeEditarse(): bool
    {
        return $this->estado->permiteEdicion();
    }

    /** ¿Se puede borrar la fila entera? Mismo corte que la edición. */
    public function puedeEliminarse(): bool
    {
        return $this->estado->permiteEliminacion();
    }

    /** ¿Ya se aprobó? Es lo que habilita a imprimir el papel. */
    public function yaFueAprobada(): bool
    {
        return ! $this->estado->estaAbierto();
    }

    /**
     * Por qué esta guía todavía no ampara un traslado. Null cuando sí ampara.
     *
     * Se resuelve en el SERVIDOR y se manda resuelto: React no vuelve a
     * evaluar el estado, que es como nacen las pantallas que mienten.
     */
    public function motivoSinAmparar(): ?string
    {
        if ($this->estaVigente()) {
            return null;
        }

        return match (true) {
            $this->sinEfecto() => 'Sin efecto: su carnet fue revocado y el titular todavía no tiene otro '.
                'carnet de comercializador vigente. Vuelve a valer cuando se apruebe el carnet nuevo.',
            $this->estado === EstadoGuia::Pendiente => 'La guía está PENDIENTE: falta que se pague '.
                'en Recaudaciones.',
            $this->estado === EstadoGuia::Revocada => 'La guía fue revocada.',
            default => 'Pasó su fecha de vencimiento.',
        };
    }

    //  Reglas de negocio

    /**
     * El vencimiento que corresponde a una emisión.
     */
    public static function vencimientoDesde(Carbon|string $emision): Carbon
    {
        return Vigencia::hasta(TramiteConVigencia::Guia, $emision);
    }

    /**
     * ¿Ampara un traslado HOY?
     *
     * Estado Y fecha: `aprobado` no dice si ya pasaron sus 5 días.
     */
    public function estaVigente(): bool
    {
        return $this->estaEnFecha() && $this->tieneCarnetQueLaAmpare();
    }

    /** Aprobada y dentro de sus 5 días, sin mirar el carnet. */
    public function estaEnFecha(): bool
    {
        return $this->estado->habilita()
            && $this->fecha_vencimiento !== null
            && $this->fecha_vencimiento->isFuture();
    }

    /**
     * ¿Hay un carnet de comercializador que la ampare? El suyo o el que lo
     * reemplazó: sin ninguno vigente, la guía de un carnet revocado no vale.
     */
    public function tieneCarnetQueLaAmpare(): bool
    {
        return $this->carnet?->amparaSusPapeles() === true;
    }

    /** Aprobada y en fecha, pero sin un carnet vigente del titular. No se reescribe. */
    public function sinEfecto(): bool
    {
        return $this->estaEnFecha() && ! $this->tieneCarnetQueLaAmpare();
    }

    /** El texto de «sin efecto» para el QR y las fichas, o null. */
    public function motivoSinEfecto(): ?string
    {
        return $this->sinEfecto() ? 'El titular no tiene un carnet de comercializador vigente que la ampare.' : null;
    }

    /** La etiqueta de estado que ven las pantallas: «Sin efecto» manda sobre «Aprobada». */
    public function etiquetaEstado(): string
    {
        return $this->sinEfecto() ? 'Sin efecto' : $this->estado->etiqueta();
    }

    public function colorEstado(): string
    {
        return $this->sinEfecto() ? 'rose' : $this->estado->color();
    }

    /** ¿Firmada y ya fuera de sus 5 días? Venció: no ampara más el traslado. */
    public function estaCaducada(): bool
    {
        return $this->estado === EstadoGuia::Aprobada
            && $this->fecha_vencimiento !== null
            && $this->fecha_vencimiento->isPast();
    }

    /** Horas que le quedan de validez. Negativo si ya venció, null sin firmar. */
    public function horasRestantes(): ?int
    {
        return $this->fecha_vencimiento === null
            ? null
            : (int) floor(now()->diffInHours($this->fecha_vencimiento, false));
    }

    //  Scopes

    /**
     * Las que amparan un traslado hoy. Se califica la columna porque
     * `guias_movimiento`, `asociaciones` y `carnets` tienen todas una columna
     * `estado` y los reportes las cruzan con join.
     */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query
            ->where($this->qualifyColumn('estado'), EstadoGuia::Aprobada)
            ->where($this->qualifyColumn('fecha_vencimiento'), '>=', now())
            ->whereHas('carnet', fn (Builder $c) => Carnet::conCarnetVigenteDelTitular($c, TipoActor::Comercializador));
    }
}
