<?php

namespace App\Http\Controllers\Publico;

use App\Enums\ConceptoArancel;
use App\Http\Controllers\Controller;
use App\Models\Configuracion;
use App\Sireb\SirebService;
use App\Sireb\TarifarioSireb;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 *  Portada institucional — la cara pública del sistema
 *
 *  Todo lo que muestra sale de `configuraciones`: ningún dato de una persona ni
 *  del trabajo interno. Ver la regla 3 de CLAUDE.md.
 */
class InicioController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('publico/inicio', [
            /*
             * Se llama `portada` y no `institucion` porque esa clave ya la
             * ocupa una prop compartida por HandleInertiaRequests, y una prop
             * de página con el mismo nombre la tapa sin avisar.
             */
            'portada' => fn (): array => $this->institucion(),

            // Solo los nombres de los productos de la guía. En caché propia, también
            // vacía: con SIREB o Ibare caídos, la portada no pregunta en cada visita.
            'especies' => fn () => Cache::remember('portada.especies', now()->addMinutes(10), fn (): array => SirebService::sinRespuestaReciente()
                ? []
                : collect(app(TarifarioSireb::class)->tarifas(ConceptoArancel::Guia) ?? [])->pluck('etiqueta')->filter()->sort()->values()->all()),
            'provincias' => config('pescador.provincias', []),
        ]);
    }

    /**
     * Los datos institucionales, todos de claves marcadas `publico` en la
     * tabla. Van con valor por defecto porque la portada tiene que dibujarse
     * igual en una base recién migrada, sin el seeder corrido.
     *
     * @return array<string, mixed>
     */
    private function institucion(): array
    {
        return [
            'nombre' => Configuracion::obtener('municipio.nombre', 'Gobierno Autónomo Departamental del Beni'),
            'sigla' => Configuracion::obtener('municipio.sigla', 'GAD-BENI'),
            'departamento' => Configuracion::obtener('municipio.departamento', 'Beni'),
            'direccion' => Configuracion::obtener('municipio.direccion'),
            'telefono' => Configuracion::obtener('municipio.telefono'),
            'email' => Configuracion::obtener('municipio.email'),

            // Todavía no es una clave sembrada: se atiende en horario de
            // oficina y el día que la unidad lo cambie, se agrega al seeder.
            'horario' => Configuracion::obtener('municipio.horario', 'Lunes a viernes, de 08:00 a 16:00'),

            'sistema' => Configuracion::obtener('sistema.nombre', 'El Pescador'),
            'descripcion' => Configuracion::obtener(
                'sistema.descripcion',
                'Carnets, autorizaciones de pesca, permisos de faena y guías de transporte del sector pesquero del Beni',
            ),
        ];
    }
}
