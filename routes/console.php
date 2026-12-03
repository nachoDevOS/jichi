<?php

/*
| Comandos de consola
*/

use Illuminate\Support\Facades\Schedule;

// El respaldo del webhook: Jichi pregunta a SIREB lo pendiente cada SIREB_MINUTOS_VERIFICACION (1 a 59;
// por defecto 10). Con topes por pasada (150 consultas, 8 min) y sin insistir si SIREB no responde.
$minutos = min(59, max(1, (int) config('jichi.sireb.minutos_verificacion')));
Schedule::command('jichi:verificar-pagos')->cron("*/{$minutos} * * * *")->withoutOverlapping(15);

// Pagos ya confirmados que Tesorería observa después: el trámite sigue aprobado y el panel lo
// avisa. El webhook avisa al momento; esto es el respaldo. Ver RevisarPagosObservadosCommand.
Schedule::command('jichi:revisar-pagos-observados')->dailyAt('06:00')->withoutOverlapping(30);
