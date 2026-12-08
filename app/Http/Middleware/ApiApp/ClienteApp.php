<?php

namespace App\Http\Middleware\ApiApp;

use App\Models\ClienteApi;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * ApiApp · SOLO de la app BeniDigital. La puerta de /api/v1/portal, ANTES del token de la
 * persona: tope por IP, clave de la app (`X-App-Key`) y versión mínima (`X-App-Version`).
 * Va antes de `auth:sanctum` en la prioridad (bootstrap/app.php). Ver docs/api/seguridad.md § 5.
 */
class ClienteApp
{
    public const ENCABEZADO_CLAVE = 'X-App-Key';

    public const ENCABEZADO_VERSION = 'X-App-Version';

    /** `id|secreto`, como la arma ClaveAppService. Lo demás ni se busca: un id no numérico revienta en PostgreSQL. */
    private const FORMATO_CLAVE = '/\A[0-9]{1,19}\|[A-Za-z0-9_]{40,120}\z/';

    private const FORMATO_VERSION = '/\A[0-9]{1,4}(\.[0-9]{1,4}){0,3}\z/';

    /** `last_used_at` se escribe como mucho una vez por hora, no en cada pedido. */
    private const ANOTAR_USO_CADA_MINUTOS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $porIp = 'api-app-ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($porIp, (int) config('pescador.app.pedidos_por_ip'))) {
            return $this->rechazo('Demasiados pedidos. Espere un minuto y vuelva a intentar.', 'demasiados_pedidos', 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($porIp));
        }
        RateLimiter::hit($porIp, 60);

        $token = $this->clave($request);

        if ($token === null) {
            $this->anotarRechazo($request);

            if (config('pescador.app.clave_obligatoria')) {
                return $this->rechazo('Esta aplicación no está autorizada. Actualícela desde la tienda.', 'app_no_autorizada', 401);
            }
        } else {
            $this->anotarUso($token);
        }

        if ($this->versionVieja($request)) {
            return $this->rechazo('Hay una versión nueva de la app. Actualícela para seguir.', 'actualizar_app', 426);
        }

        return $next($request);
    }

    /** El token de la clave si es de una app viva y no venció; null en cualquier otro caso. */
    private function clave(Request $request): ?PersonalAccessToken
    {
        $clave = (string) $request->header(self::ENCABEZADO_CLAVE, '');

        if (preg_match(self::FORMATO_CLAVE, $clave) !== 1) {
            return null;
        }

        // findToken compara el hash con hash_equals. Un token de persona (`portal`) no sirve acá.
        $token = PersonalAccessToken::findToken($clave);

        $valida = $token !== null
            && $token->tokenable_type === ClienteApi::class
            && $token->tokenable !== null // una revocada tiene baja lógica: no se encuentra
            && $token->can(ClienteApi::HABILIDAD)
            && ($token->expires_at === null || $token->expires_at->isFuture());

        return $valida ? $token : null;
    }

    /** Sin versión mínima configurada no se controla. Sin el encabezado, o mal escrito, es vieja. */
    private function versionVieja(Request $request): bool
    {
        $minima = config('pescador.app.version_minima');

        if (! $minima) {
            return false;
        }

        $version = (string) $request->header(self::ENCABEZADO_VERSION, '');

        return preg_match(self::FORMATO_VERSION, $version) !== 1 || version_compare($version, $minima, '<');
    }

    private function anotarUso(PersonalAccessToken $token): void
    {
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinutes(self::ANOTAR_USO_CADA_MINUTOS))) {
            $token->forceFill(['last_used_at' => now()])->save();
        }
    }

    /** Al log, una vez por minuto por IP: un ataque no llena el disco. La clave nunca se escribe. */
    private function anotarRechazo(Request $request): void
    {
        RateLimiter::attempt('api-app-log:'.$request->ip(), 1, fn () => Log::warning('API de la app: pedido sin clave válida', [
            'ip' => $request->ip(),
            'ruta' => $request->path(),
            'motivo' => $request->headers->has(self::ENCABEZADO_CLAVE) ? 'clave_invalida' : 'sin_clave',
            'obligatoria' => (bool) config('pescador.app.clave_obligatoria'),
            'agente' => mb_substr((string) $request->userAgent(), 0, 120),
        ]), 60);
    }

    private function rechazo(string $mensaje, string $codigo, int $estado): JsonResponse
    {
        return response()->json(['message' => $mensaje, 'codigo' => $codigo], $estado);
    }
}
