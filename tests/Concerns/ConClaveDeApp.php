<?php

namespace Tests\Concerns;

use App\Http\Middleware\ApiApp\ClienteApp;
use App\Models\User;
use App\Services\ClaveAppService;

/**
 * Las pruebas que llaman a /api/v1/portal entran como la app de verdad: con una clave
 * activa en `X-App-Key`. Laravel corre setUpConClaveDeApp() solo, después de RefreshDatabase.
 */
trait ConClaveDeApp
{
    protected string $claveApp;

    protected function setUpConClaveDeApp(): void
    {
        $quien = User::create(['name' => 'Seguridad', 'email' => 'seguridad@prueba.bo', 'password' => 'x']);
        [, $this->claveApp] = app(ClaveAppService::class)->generar('BeniDigital pruebas', $quien);

        $this->withHeader(ClienteApp::ENCABEZADO_CLAVE, $this->claveApp);
    }
}
