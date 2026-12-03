<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Canales privados de Reverb. Ver docs/modulos/TIEMPO-REAL.md.
*/

// El del panel: todos los funcionarios (03/12/2026). Una cuenta del portal nunca entra.
Broadcast::channel('panel', fn (User $usuario): bool => ! $usuario->esBeneficiario());

// El del portal web: cada cuenta de beneficiario, solo el suyo (03/12/2026). Un funcionario no entra.
Broadcast::channel('portal.{cuenta}', fn (User $usuario, string $cuenta): bool => $usuario->esBeneficiario() && $usuario->id === (int) $cuenta);
