<?php

use App\Http\Middleware\ApiApp\ClienteApp;
use App\Http\Middleware\ApiApp\Idempotente;
use App\Http\Middleware\ApiApp\SoloBeneficiarioApp;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SoloBeneficiario;
use App\Http\Middleware\SoloFuncionario;
use App\Sireb\SirebException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['apariencia']);

        // Coolify pone Traefik adelante: sin esto Laravel arma URLs http:// y el navegador bloquea los assets.
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'permiso' => PermissionMiddleware::class,
            'funcionario' => SoloFuncionario::class,
            'beneficiario' => SoloBeneficiario::class,
            'beneficiario.app' => SoloBeneficiarioApp::class,
            'cliente.app' => ClienteApp::class,
            'idempotente' => Idempotente::class,
        ]);

        // La clave de la app y el tope por IP, ANTES del token: si no, un 401 de auth:sanctum se salta los dos.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ClienteApp::class);

        // Sin sesión en /mi-cuenta va al login del portal, no al de funcionarios.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('mi-cuenta', 'mi-cuenta/*') ? route('portal.ingresar') : route('login'),
        );
        $middleware->redirectUsersTo(
            fn (Request $request) => $request->user()?->esBeneficiario() ? route('portal.inicio') : route($request->user()?->rutaInicio() ?? 'dashboard'),
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // SIREB frenó una acción del panel (anular al corregir o eliminar): aviso rojo, nada cambió.
        $exceptions->render(fn (SirebException $e, Request $request) => $request->expectsJson()
            ? null
            : back()->withInput()->with('error', $e->paraVentanilla()));
    })->create();
