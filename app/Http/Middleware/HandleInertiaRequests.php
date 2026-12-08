<?php

namespace App\Http\Middleware;

use App\Models\Configuracion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $usuario = $request->user();

        return [
            ...parent::share($request),

            'auth' => [
                'user' => $usuario ? [
                    'id' => $usuario->id,
                    'name' => $usuario->name,
                    'email' => $usuario->email,
                    'es_beneficiario' => $usuario->esBeneficiario(),
                    // La foto es del panel: a la cuenta del portal no se le manda.
                    'foto_url' => $usuario->esBeneficiario() ? null : User::FOTO,
                    'roles' => $usuario->getRoleNames(),
                    'permisos' => $usuario->getAllPermissions()->pluck('name'),
                ] : null,
            ],

            'institucion' => fn (): array => [
                'sistema' => Configuracion::obtener('sistema.nombre', 'El Pescador'),
                'municipio' => Configuracion::obtener('municipio.nombre'),
                'sigla' => Configuracion::obtener('municipio.sigla'),
                'moneda' => Configuracion::obtener('general.simbolo_moneda', 'Bs'),
            ],

            /*
             * El límite de peso y los formatos de archivo, para que el
             * navegador avise ANTES de subir en vez de esperar el rechazo del
             * servidor. Sale de config/pescador.php: es el mismo número que usan
             * las reglas de validación, no una copia escrita en React.
             */
            'archivos' => fn (): array => [
                'max_kb' => config('pescador.archivos.max_kb'),
                'mimes' => config('pescador.archivos.mimes'),
                'mimes_imagen' => config('pescador.archivos.mimes_imagen'),
                // El comprobante del pago manual: otro peso (el de SIREB, o menos).
                'comprobante_pago_max_kb' => config('pescador.archivos.comprobante_pago_max_kb'),
            ],

            // Toast notifications: se leen una sola vez y se descartan.
            'flash' => [
                'exito' => fn () => $request->session()->get('exito'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
                // Amarillo: se hizo, pero falta algo (p. ej. registrar en Recaudaciones).
                'aviso' => fn () => $request->session()->get('aviso'),
                // La clave temporal del portal: se muestra UNA vez, para dictarla o imprimirla.
                'cuenta_portal' => fn () => $request->session()->get('cuenta_portal'),
                // La clave de la app recién generada (Seguridad › Claves de la app): también UNA vez.
                'clave_app' => fn () => $request->session()->get('clave_app'),
                // Inertia 3 reusa la prop si llega igual: sin esto, el mismo mensaje dos veces seguidas no salía.
                'id' => fn () => collect(['exito', 'error', 'info', 'aviso'])->contains(fn ($c) => $request->session()->has($c))
                    ? (string) Str::uuid() : null,
            ],

            'ziggy' => fn (): array => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],

            'apariencia' => fn (): string => $request->cookie('apariencia') ?? 'system',

            // APP_ENV, solo al panel: fuera de `production` la barra lateral va en ámbar con la franja
            // del entorno. Al público y al portal no se les da esa pista interna.
            'entorno' => $usuario && ! $usuario->esBeneficiario() ? app()->environment() : null,
        ];
    }
}
