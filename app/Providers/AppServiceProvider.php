<?php

namespace App\Providers;

use Illuminate\Foundation\DevCommands;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // `composer run dev` no traía el programador: sin él nadie verifica pagos solo
        // y había que apretar «Verificar pago». En producción lo hace el cron de schedule:run.
        DevCommands::artisan('schedule:work', 'scheduler');

        // Reverb, el aviso de aprobación en vivo (docs/modulos/TIEMPO-REAL.md). Solo si el .env
        // lo configura: sin REVERB_APP_KEY no arranca y el panel no muestra el aviso.
        if (config('broadcasting.default') === 'reverb' && config('reverb.apps.apps.0.key')) {
            DevCommands::artisan('reverb:start', 'reverb');
        }
    }
}
