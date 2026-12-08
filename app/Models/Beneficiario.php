<?php

namespace App\Models;

use App\Enums\EstadoAprovechamiento;
use App\Enums\EstadoCarnet;
use App\Enums\EstadoFaena;
use App\Enums\EstadoGuia;
use App\Enums\TipoActor;
use App\Support\Archivos;
use App\Support\Sql;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/*
 * La persona, una sola vez. No hay columna de rol: quien pesca y además
 * comercializa es UNA ficha con DOS carnets. El rol es del documento.
 */
#[Appends(['documento_identidad', 'foto_url', 'edad'])]
#[Fillable([
    'ci',
    'complemento',
    'departamento_id',
    'primerNombre',
    'segundoNombre',
    'apellidoPaterno',
    'apellidoMaterno',
    'apellidoCasado',
    'fechaNacimiento',
    'genero',
    'nacionalidad',
    'domicilio_departamento_id',
    'provincia_id',
    'municipio_id',
    'localidad_id',
    'direccion',
    'telefono',
    'email',
])]
class Beneficiario extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    /**
     * `foto` NO está en Fillable a propósito: la ruta la escribe
     * StorageController después de subir el archivo, y dejarla asignable en
     * masa permitiría que un formulario mandara una ruta arbitraria.
     */
    protected $attributes = [
        'nacionalidad' => 'Boliviana',
    ];

    /** Las cinco partes del nombre: se guardan en mayúscula, como en la cédula. */
    public const PARTES_NOMBRE = ['primerNombre', 'segundoNombre', 'apellidoPaterno', 'apellidoMaterno', 'apellidoCasado'];

    protected function casts(): array
    {
        return [
            'fechaNacimiento' => 'date',
        ];
    }

    /**
     * En el modelo y no en el formulario: así valen igual el panel, el portal, la app
     * y los seeders. No con mutadores: un método `primerNombre()` pasa por relación.
     */
    protected static function booted(): void
    {
        static::saving(function (Beneficiario $b): void {
            foreach (self::PARTES_NOMBRE as $parte) {
                if (filled($b->{$parte})) {
                    $b->{$parte} = mb_strtoupper(trim((string) $b->{$parte}), 'UTF-8');
                }
            }
        });
    }

    /**
     * El nombre armado, en SQL.
     */
    private const SQL_NOMBRE = <<<'SQL'
        COALESCE("primerNombre", '') || ' ' ||
        COALESCE("segundoNombre", '') || ' ' ||
        COALESCE("apellidoPaterno", '') || ' ' ||
        COALESCE("apellidoMaterno", '') || ' ' ||
        COALESCE("apellidoCasado", '')
        SQL;

    /**
     * Junta las cinco partes del nombre en el orden en que se lee una cédula.
     */
    protected function nombreCompleto(): Attribute
    {
        return Attribute::get(function (): string {
            $partes = [
                $this->primerNombre,
                $this->segundoNombre,
                $this->apellidoPaterno,
                $this->apellidoMaterno,
            ];

            if (filled($this->apellidoCasado)) {
                $partes[] = 'de '.$this->apellidoCasado;
            }

            // array_filter descarta las partes vacías —segundo nombre y apellido
            // materno son opcionales— y así no quedan dobles espacios en medio.
            return trim(implode(' ', array_filter($partes, fn ($p): bool => filled($p))));
        });
    }

    /**
     * Primer nombre y primer apellido, para el saludo de la app: «Ignacio Molina». Sin paterno va el
     * materno. Se guardan en mayúscula (como en la cédula); el saludo va en letra de nombre propio.
     */
    protected function nombreCorto(): Attribute
    {
        return Attribute::get(fn (): string => mb_convert_case(trim(implode(' ', array_filter([
            $this->primerNombre,
            filled($this->apellidoPaterno) ? $this->apellidoPaterno : $this->apellidoMaterno,
        ], fn ($p): bool => filled($p)))), MB_CASE_TITLE, 'UTF-8'));
    }

    /** La cédula tal como se imprime en el carnet: «1234567-1A BN». */
    protected function documentoIdentidad(): Attribute
    {
        return Attribute::get(fn (): string => trim(implode(' ', array_filter([
            $this->ci.($this->complemento ? '-'.$this->complemento : ''),
            // El código sale del mapa memorizado y NO de la relación: se usa
            // en cada fila de cada listado. Ver Departamento::codigoDe().
            Departamento::codigoDe($this->departamento_id),
        ]))));
    }

    /** El código del departamento, suelto: «BN». Null si no se cargó. */
    protected function expedido(): Attribute
    {
        return Attribute::get(fn (): ?string => Departamento::codigoDe($this->departamento_id));
    }

    /**
     * Los años cumplidos hoy. NULL si la ficha no tiene fecha de nacimiento.
     */
    protected function edad(): Attribute
    {
        return Attribute::get(
            fn (): ?int => $this->fechaNacimiento === null
                ? null
                : (int) floor($this->fechaNacimiento->diffInYears(now())),
        );
    }

    /**
     * La dirección para mostrar la foto. NULL si la ficha no tiene.
     */
    protected function fotoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => Archivos::url($this->foto));
    }

    //  Relaciones

    /**
     * Dónde se expidió su cédula.
     *
     * Se usa para mostrar el NOMBRE completo —«Beni»—; el código corto lo
     * resuelve el accesor sin tocar esta relación, así que los listados no
     * necesitan cargarla.
     */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    /** Dónde vive: de Territorio. Con withTrashed: dar de baja el catálogo no borra el domicilio. */
    public function domicilioDepartamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'domicilio_departamento_id');
    }

    public function provincia(): BelongsTo
    {
        return $this->belongsTo(Provincia::class)->withTrashed();
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class)->withTrashed();
    }

    public function localidad(): BelongsTo
    {
        return $this->belongsTo(Localidad::class)->withTrashed();
    }

    /** Su cuenta del portal /mi-cuenta, si se la dieron en ventanilla. */
    public function cuenta(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /** Sus credenciales: puede tener una de pescador y otra de comercializador. */
    public function carnets(): HasMany
    {
        return $this->hasMany(Carnet::class);
    }

    /** Sus bolsas madre, de todas las gestiones. */
    public function aprovechamientos(): HasMany
    {
        return $this->hasMany(AprovechamientoPesq::class);
    }

    /**
     * Las guías que emitió COMO COMERCIALIZADOR.
     */
    public function guias(): HasManyThrough
    {
        // A TRAVÉS de sus carnets: la guía cuelga del carnet, no de la persona.
        return $this->hasManyThrough(
            GuiaMovimiento::class,
            Carnet::class,
            'beneficiario_id',  // FK en carnets
            'carnet_id',        // FK en guias_movimiento
            'id',
            'id',
        );
    }

    /**
     * Los permisos de faena que pidió COMO PESCADOR.
     */
    public function faenas(): HasManyThrough
    {
        // A TRAVÉS de sus carnets, como las guías: la faena cuelga del carnet.
        return $this->hasManyThrough(
            PermisoFaena::class,
            Carnet::class,
            'beneficiario_id',  // FK en carnets
            'carnet_id',        // FK en permisos_faena
            'id',
            'id',
        );
    }

    /**
     * ¿Pagó alguna vez un permiso de faena? Sin eso no se le compra pescado (04/12/2026), ver
     * `AprovechamientoPesq::motivoSinGuia()`. Usa el `withExists(conFaenaPagada())` si vino en la consulta.
     */
    public function pagoAlgunaFaena(): bool
    {
        if (array_key_exists('pago_alguna_faena', $this->getAttributes())) {
            return (bool) $this->getAttributes()['pago_alguna_faena'];
        }

        return $this->faenas()->whereIn((new PermisoFaena)->qualifyColumn('estado'), EstadoFaena::pagados())->exists();
    }

    /** Para `withExists()`: el mismo criterio que `pagoAlgunaFaena()`, en la consulta del listado. */
    public static function conFaenaPagada(): array
    {
        return ['faenas as pago_alguna_faena' => fn ($q) => $q->whereIn((new PermisoFaena)->qualifyColumn('estado'), EstadoFaena::pagados())];
    }

    //  Domicilio

    /** Las relaciones que leen los dos métodos de abajo: precargarlas en un listado. */
    public const RELACIONES_DOMICILIO = ['domicilioDepartamento:id,nombre', 'provincia:id,nombre', 'municipio:id,nombre', 'localidad:id,nombre'];

    /**
     * Los nombres del domicilio. `lugar` es lo que se imprime como localidad (la del
     * municipio si no la cargaron) y `region`, la provincia (el departamento, si no se cargó).
     *
     * @return array{departamento: ?string, provincia: ?string, municipio: ?string, localidad: ?string, lugar: ?string, region: ?string}
     */
    public function domicilio(): array
    {
        $nombres = [
            'departamento' => $this->domicilioDepartamento?->nombre,
            'provincia' => $this->provincia?->nombre,
            'municipio' => $this->municipio?->nombre,
            'localidad' => $this->localidad?->nombre,
        ];

        return [
            ...$nombres,
            'lugar' => $nombres['localidad'] ?? $nombres['municipio'],
            'region' => $nombres['provincia'] ?? $nombres['departamento'],
        ];
    }

    /** «Barrio Pompeya · Loma Suárez · Trinidad · Cercado · Beni», sin vacíos ni repetidos. */
    public function domicilioEnUnRenglon(): string
    {
        $d = $this->domicilio();

        return implode(' · ', array_unique(array_filter([
            $this->direccion, $d['localidad'], $d['municipio'], $d['provincia'], $d['departamento'],
        ], fn ($p): bool => filled($p))));
    }

    //  Reglas de negocio

    /**
     *  La credencial vigente de esta persona para esta actividad, o NULL
     */
    public function carnetVigenteDe(TipoActor $tipo): ?Carnet
    {
        if ($this->relationLoaded('carnets')) {
            return $this->carnets->first(
                fn (Carnet $c): bool => $c->tipo_actor === $tipo && $c->estaVigente(),
            );
        }

        return $this->carnets()
            ->where('tipo_actor', $tipo)
            ->where('estado', EstadoCarnet::Aprobado)
            ->whereDate('fecha_vencimiento', '>=', now()->toDateString())
            ->latest('fecha_emision')
            ->latest('id')
            ->first();
    }

    /** Lo que falta pagar en SIREB: la suma de sus documentos pendientes. */
    public function deudaTotal(): float
    {
        return round(
            (float) $this->carnets()->where('carnets.estado', EstadoCarnet::Pendiente)->sum('carnets.monto')
            + (float) $this->aprovechamientos()->where('aprovechamientos_pesq.estado', EstadoAprovechamiento::Pendiente)->sum('aprovechamientos_pesq.monto')
            + (float) $this->guias()->where('guias_movimiento.estado', EstadoGuia::Pendiente)->sum('guias_movimiento.monto')
            + (float) $this->faenas()->where('permisos_faena.estado', EstadoFaena::Pendiente)->sum('permisos_faena.monto'),
            2,
        );
    }

    //  Scopes

    /**
     * Búsqueda de ventanilla: CI, nombre, email o teléfono.
     */
    public function scopeBuscar(Builder $query, ?string $termino): Builder
    {
        if (blank($termino)) {
            return $query;
        }

        // Se escapan % y _ porque en LIKE son comodines: una búsqueda de
        // «100%» traería todo el padrón si no se neutralizan.
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($termino)).'%';
        $operador = Sql::like($query->getConnection());

        return $query->where(function (Builder $q) use ($like, $operador) {
            $q->where('ci', $operador, $like)
                ->orWhereRaw('('.self::SQL_NOMBRE.') '.$operador.' ?', [$like])
                ->orWhere('email', $operador, $like)
                ->orWhere('telefono', $operador, $like);
        });
    }

    /**
     * Orden alfabético del padrón: por apellido, como cualquier lista oficial.
     *
     * Se ordena por columnas reales y no por el nombre concatenado justamente
     * para que el índice `beneficiarios_nombre_index` pueda usarse.
     */
    public function scopeOrdenAlfabetico(Builder $query): Builder
    {
        return $query
            ->orderBy('apellidoPaterno')
            ->orderBy('apellidoMaterno')
            ->orderBy('primerNombre');
    }
}
