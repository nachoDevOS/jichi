<?php

namespace App\Sireb;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cliente del gateway de Recaudaciones con el token de Ibare: lee el catálogo
 * del SEDAG y registra liquidaciones. Ver docs/modulos/SIREB.md.
 */
class SirebService
{
    private const CACHE_TOKEN = 'sireb.token';

    private const CACHE_SERVICIOS = 'sireb.servicios';

    private const RUTA_SERVICIOS = '/api/v1/catalogo/servicios';

    private const RUTA_ENTIDADES_BANCARIAS = '/api/v1/entidades-bancarias';

    private const RUTA_LIQUIDACIONES = '/api/v1/liquidaciones';

    /** Reintentos de una escritura ante red, timeout o 5xx, siempre con la misma clave. */
    private const REINTENTOS = 2;

    /**
     * Token de máquina (client_credentials) emitido por Ibare. Sin refresh_token:
     * vencido, se pide otro con las mismas credenciales.
     */
    public function token(bool $refrescar = false): string
    {
        if (! $refrescar && is_string($token = Cache::get(self::CACHE_TOKEN))) {
            return $token;
        }

        $url = config('pescador.sireb.ibare_url').'/oauth/token';
        $datos = [
            'grant_type' => 'client_credentials',
            'client_id' => config('pescador.sireb.client_id'),
            'client_secret' => config('pescador.sireb.client_secret'),
        ];
        $inicio = microtime(true);

        try {
            $respuesta = Http::asForm()->acceptJson()
                ->timeout(config('pescador.sireb.timeout'))
                ->post($url, $datos);
        } catch (ConnectionException $e) {
            $this->registrar('post', $url, $datos, null, $inicio, $e->getMessage());

            throw SirebException::noResponde();
        }

        $this->registrar('post', $url, $datos, $respuesta, $inicio);
        $token = $respuesta->json('access_token');

        if (! $respuesta->successful() || ! is_string($token)) {
            throw SirebException::rechazado($respuesta->status());
        }

        // Un minuto antes de que venza, para no usarlo en el borde.
        $vida = max(60, (int) $respuesta->json('expires_in', 600) - 60);
        Cache::put(self::CACHE_TOKEN, $token, now()->addSeconds($vida));

        return $token;
    }

    /**
     * Una página del catálogo TAL COMO LA MANDA SIREB, sin resumir ni cachear.
     * SIREB filtra por la dependencia del token: solo llegan servicios del SEDAG.
     * Con `tarifas=todas`: cada tarifa trae `estado`, `tarifario_estado` y `liquidable`.
     */
    public function catalogoCrudo(int $pagina = 1): array
    {
        return $this->get(self::RUTA_SERVICIOS, ['pagina' => $pagina, 'por_pagina' => 100, 'tarifas' => 'todas']) ?? [];
    }

    /**
     * Todos los servicios del SEDAG con sus tarifas, juntando las páginas.
     * En caché `SIREB_CACHE_MINUTOS` (2): solo para mostrar; lo que se cobra va sin caché.
     */
    public function servicios(bool $refrescar = false): array
    {
        if ($refrescar) {
            Cache::forget(self::CACHE_SERVICIOS);
        }

        return Cache::remember(self::CACHE_SERVICIOS, now()->addMinutes(config('pescador.sireb.cache_minutos')), function (): array {
            $servicios = [];
            $pagina = 1;

            do {
                $cuerpo = $this->catalogoCrudo($pagina);
                array_push($servicios, ...($cuerpo['data'] ?? []));
                $pagina++;
            } while ($pagina <= (int) ($cuerpo['meta']['total_paginas'] ?? 1));

            return $servicios;
        });
    }

    /**
     * Igual que servicios(), pero null si SIREB no responde: para las pantallas
     * que solo MUESTRAN precios y tienen que abrir igual.
     */
    public function serviciosSiResponde(): ?array
    {
        try {
            return $this->servicios();
        } catch (SirebException) {
            return null;
        }
    }

    /**
     * Una tarifa con su servicio adentro (`servicio`), sin caché: el estado y el
     * precio son los de ahora. Null si SIREB no la tiene bajo ese servicio.
     */
    public function tarifa(string $servicioId, string $tarifaId): ?array
    {
        return $this->get(self::RUTA_SERVICIOS.'/'.$this->id($servicioId).'/tarifas/'.$this->id($tarifaId))['data'] ?? null;
    }

    /**
     * Registra la deuda en SIREB y devuelve la liquidación (`id`, `codigo_publico`…).
     * `$cuerpo`: `cliente` {ci_nit, nombre_completo}, `referencia_externa` e `items`;
     * SIREB crea al cliente si su C.I. no existe. Con la misma `$clave` devuelve la
     * original en vez de crear otra, así que se puede reintentar con ella.
     */
    public function registrarLiquidacion(array $cuerpo, string $clave): array
    {
        $respuesta = $this->enviar('post', self::RUTA_LIQUIDACIONES, $cuerpo, ['Idempotency-Key' => $clave], self::REINTENTOS);

        return $this->liquidacionDe($respuesta, $cuerpo['referencia_externa'] ?? null);
    }

    /**
     * El detalle de una liquidación: su `estado` (pendiente / pagada / anulada /
     * vencida) y su `pago` (boleta, banco, fecha, `confirmado`). Null si no existe.
     *
     * @throws SirebException
     */
    public function liquidacion(string $liquidacionId): ?array
    {
        return $this->get(self::RUTA_LIQUIDACIONES.'/'.$this->id($liquidacionId))['data'] ?? null;
    }

    /**
     * Una página del listado de liquidaciones del SEDAG (`estado`, `desde`, `hasta`…), de a
     * 100. Lo usa la revisión diaria de pagos observados.
     *
     * @param  array<string, string>  $filtros
     * @return array{data: list<array<string, mixed>>, total_paginas: int}
     *
     * @throws SirebException
     */
    public function liquidaciones(array $filtros, int $pagina = 1): array
    {
        $respuesta = $this->get(self::RUTA_LIQUIDACIONES, [...$filtros, 'pagina' => $pagina, 'por_pagina' => 100]);

        return [
            'data' => array_values(array_filter($respuesta['data'] ?? [], 'is_array')),
            'total_paginas' => max(1, (int) ($respuesta['meta']['total_paginas'] ?? 1)),
        ];
    }

    /** @return list<array{id: string, nombre: string}> Bancos activos en este momento, sin caché. */
    public function entidadesBancarias(): array
    {
        $datos = $this->get(self::RUTA_ENTIDADES_BANCARIAS)['data'] ?? null;

        if (! is_array($datos) || ! array_is_list($datos)) {
            throw SirebException::noResponde();
        }

        $bancos = [];
        foreach ($datos as $banco) {
            if (! is_string($banco['id'] ?? null) || ! is_string($banco['nombre'] ?? null)) {
                throw SirebException::noResponde();
            }

            $bancos[] = ['id' => $banco['id'], 'nombre' => $banco['nombre']];
        }

        return $bancos;
    }

    /** El banco puede haberse inactivado desde que se abrió la lista. Null solo en un 404. */
    public function entidadBancaria(string $id): ?array
    {
        $respuesta = $this->get(self::RUTA_ENTIDADES_BANCARIAS.'/'.$this->id($id));

        if ($respuesta === null) {
            return null;
        }

        return is_array($respuesta['data'] ?? null) ? $respuesta['data'] : throw SirebException::noResponde();
    }

    /**
     * Carga la boleta con que se pagó. Queda `pendiente` hasta que la valida un encargado
     * de SIREB. Sin Idempotency-Key, pero reintentar es seguro: un segundo pago da `PAGO_YA_EXISTE`.
     * Desde HU-104 (03/12/2026) va en multipart con el comprobante OBLIGATORIO en `archivos[]`.
     *
     * @param  list<UploadedFile>  $archivos  De 1 a 5: JPG, PNG o PDF.
     *
     * @throws SirebException
     */
    public function registrarPagoManual(
        string $liquidacionId,
        string $numeroBoleta,
        ?string $entidadBancariaId,
        ?string $entidadBancaria,
        string $fechaDeposito,
        array $archivos,
    ): array {
        $ruta = self::RUTA_LIQUIDACIONES.'/'.$this->id($liquidacionId).'/pago-manual';
        $banco = $entidadBancariaId !== null
            ? ['entidad_bancaria_id' => $entidadBancariaId]
            : ['entidad_bancaria' => mb_substr((string) $entidadBancaria, 0, 100)];
        $respuesta = $this->enviar('post', $ruta, [
            'numero_boleta' => mb_substr($numeroBoleta, 0, 50),
            ...$banco,
            'fecha_deposito' => $fechaDeposito,
        ], reintentos: self::REINTENTOS, archivos: $archivos);

        if (in_array($respuesta->status(), [404, 422], true)) {
            throw SirebException::liquidacionRechazada(
                (string) $respuesta->json('codigo'),
                $respuesta->status() === 422 ? (array) $respuesta->json('detalles') : [],
            );
        }

        return $this->cuerpo($respuesta, $ruta)['data'] ?? [];
    }

    /**
     * El QR con que se paga la liquidación (`imagen` PNG en base64, `vence_en`, `simulado`…).
     * Mientras siga vigente SIREB devuelve el mismo. Null si el entorno no cobra por QR
     * (`503 PAGO_QR_NO_DISPONIBLE`): se paga por depósito. Ver docs/modulos/PAGO-QR.md.
     *
     * @throws SirebException
     */
    public function qrDePago(string $liquidacionId): ?array
    {
        // Sin reintentos: un 503 es una respuesta («no hay QR»), no una caída.
        $ruta = self::RUTA_LIQUIDACIONES.'/'.$this->id($liquidacionId).'/qr';
        $respuesta = $this->enviar('post', $ruta);

        if ($respuesta->status() === 503 && $respuesta->json('codigo') === 'PAGO_QR_NO_DISPONIBLE') {
            return null;
        }

        if (in_array($respuesta->status(), [404, 422], true)) {
            throw SirebException::liquidacionRechazada((string) $respuesta->json('codigo'));
        }

        return $this->cuerpo($respuesta, $ruta)['data'] ?? throw SirebException::noResponde();
    }

    /**
     * Paga un QR de prueba (`simulado: true`), como hará la pasarela con uno real. Solo
     * existe en test: en producción SIREB responde `404 QR_SIMULADO_DESHABILITADO`.
     *
     * @throws SirebException
     */
    public function simularPagoQr(string $liquidacionId, string $transaccionId): array
    {
        $ruta = self::RUTA_LIQUIDACIONES.'/'.$this->id($liquidacionId).'/qr/simular-pago';
        $respuesta = $this->enviar('post', $ruta, ['transaccion_id' => $transaccionId]);

        if (in_array($respuesta->status(), [404, 422], true)) {
            throw SirebException::liquidacionRechazada((string) $respuesta->json('codigo'));
        }

        return $this->cuerpo($respuesta, $ruta)['data'] ?? [];
    }

    /**
     * Anula en SIREB una liquidación pendiente y sin pago. Anular dos veces no
     * falla: si SIREB dice que ya está anulada, se da por hecho.
     */
    public function anularLiquidacion(string $liquidacionId, string $motivo): void
    {
        $ruta = self::RUTA_LIQUIDACIONES.'/'.$this->id($liquidacionId).'/anular';
        $respuesta = $this->enviar('patch', $ruta, ['motivo' => mb_substr($motivo, 0, 500)], reintentos: self::REINTENTOS);

        if ($respuesta->status() === 422) {
            if (($this->liquidacion($liquidacionId)['estado'] ?? null) === 'anulada') {
                return;
            }
        }

        $this->liquidacionDe($respuesta, $liquidacionId);
    }

    /** La liquidación de una respuesta; un 404 o 422 es un «no» de SIREB con su código. */
    private function liquidacionDe(Response $respuesta, ?string $referencia): array
    {
        if (in_array($respuesta->status(), [404, 422], true)) {
            throw SirebException::liquidacionRechazada((string) $respuesta->json('codigo'));
        }

        $liquidacion = $this->cuerpo($respuesta, self::RUTA_LIQUIDACIONES)['data'] ?? null;

        if (! is_array($liquidacion) || ! isset($liquidacion['id'])) {
            throw SirebException::noResponde();
        }

        return $liquidacion;
    }

    /** La respuesta de SIREB, o null si el recurso no existe (404). */
    private function get(string $ruta, array $consulta = []): ?array
    {
        $respuesta = $this->enviar('get', $ruta, $consulta);

        return $respuesta->status() === 404 ? null : $this->cuerpo($respuesta, $ruta);
    }

    /** Pide con el token en caché; si SIREB dice 401 (pudo vencer en el medio), pide otro y reintenta una vez. */
    /** @param  list<UploadedFile>  $archivos  Con archivos, va en multipart como `archivos[]`. */
    private function enviar(string $metodo, string $ruta, array $datos = [], array $cabeceras = [], int $reintentos = 0, array $archivos = []): Response
    {
        $respuesta = $this->pedir($metodo, $ruta, $datos, $cabeceras, $reintentos, $this->token(), $archivos);

        if ($respuesta->status() === 401) {
            $respuesta = $this->pedir($metodo, $ruta, $datos, $cabeceras, $reintentos, $this->token(refrescar: true), $archivos);
        }

        if (in_array($respuesta->status(), [401, 403], true)) {
            throw SirebException::rechazado($respuesta->status());
        }

        return $respuesta;
    }

    /** Se anota cuando SIREB no contesta: lo automático (comando, portal) no insiste mientras dure. */
    private const CACHE_SIN_RESPUESTA = 'sireb:sin-respuesta';

    /** ¿SIREB dejó de contestar hace menos de 2 minutos? El botón manual igual prueba. */
    public static function sinRespuestaReciente(): bool
    {
        return Cache::has(self::CACHE_SIN_RESPUESTA);
    }

    /** `$reintentos`: veces de más ante red, timeout o 5xx, con 1 s de pausa. Un 4xx no cambia por insistir. */
    private function pedir(string $metodo, string $ruta, array $datos, array $cabeceras, int $reintentos, string $token, array $archivos = []): Response
    {
        $url = config('pescador.sireb.url').$ruta;
        $inicio = microtime(true);
        $http = Http::acceptJson();

        // El contenido va como TEXTO, no como stream: un reintento tiene que poder mandarlo otra vez.
        foreach ($archivos as $archivo) {
            $http = $http->attach('archivos[]', (string) file_get_contents($archivo->getRealPath()), $archivo->getClientOriginalName(), ['Content-Type' => $archivo->getMimeType()]);
        }

        // Al log va el nombre y el tamaño, nunca el contenido.
        $registrados = $archivos === [] ? $datos : [...$datos, 'archivos' => array_map(
            fn (UploadedFile $a): string => $a->getClientOriginalName().' ('.round($a->getSize() / 1024).' KB)',
            $archivos,
        )];

        try {
            $respuesta = $http
                ->withToken($token)
                ->withHeaders($cabeceras)
                ->connectTimeout(5)
                ->timeout(config('pescador.sireb.timeout'))
                ->retry(
                    $reintentos + 1,
                    1000,
                    fn (Throwable $e): bool => $e instanceof ConnectionException
                        || ($e instanceof RequestException && $e->response->serverError()),
                    throw: false,
                )
                ->{$metodo}($url, $datos);
        } catch (ConnectionException $e) {
            $this->registrar($metodo, $url, $registrados, null, $inicio, $e->getMessage());
            Cache::put(self::CACHE_SIN_RESPUESTA, true, now()->addMinutes(2));

            throw SirebException::noResponde();
        }

        $this->registrar($metodo, $url, $registrados, $respuesta, $inicio);

        return $respuesta;
    }

    /** Claves que nunca se escriben en el log, ni de ida ni de vuelta. */
    private const OCULTAS = ['client_secret', 'access_token', 'refresh_token', 'password'];

    /** Tope del cuerpo en el log: una página del catálogo puede ser enorme. */
    private const MAX_CUERPO = 20000;

    /**
     * Anota en storage/logs/sireb-AAAA-MM-DD.log qué se pidió y qué contestó:
     * info si salió bien, warning si SIREB dijo que no, error si no contestó.
     */
    private function registrar(string $metodo, string $url, array $datos, ?Response $respuesta, float $inicio, ?string $falla = null): void
    {
        $ms = (int) round((microtime(true) - $inicio) * 1000);
        $usuario = auth()->user();

        $contexto = [
            'quien' => $usuario ? "{$usuario->name} (#{$usuario->id})" : (app()->runningInConsole() ? 'automático' : 'sin sesión'),
            'enviado' => $this->ocultar($datos),
        ];

        if ($respuesta === null) {
            Log::channel('sireb')->error('SIN RESPUESTA '.mb_strtoupper($metodo)." {$url} en {$ms} ms", $contexto + ['error' => $falla]);

            return;
        }

        $json = $respuesta->json();
        $contexto['respuesta'] = is_array($json) ? $this->ocultar($json) : mb_substr($respuesta->body(), 0, self::MAX_CUERPO);

        if (is_array($contexto['respuesta']) && strlen($respuesta->body()) > self::MAX_CUERPO) {
            $contexto['respuesta'] = mb_substr(json_encode($contexto['respuesta'], JSON_UNESCAPED_UNICODE), 0, self::MAX_CUERPO).'… (recortado)';
        }

        $linea = mb_strtoupper($metodo)." {$url} → {$respuesta->status()} en {$ms} ms";

        $respuesta->successful()
            ? Log::channel('sireb')->info("OK {$linea}", $contexto)
            : Log::channel('sireb')->warning("ERROR {$linea}", $contexto);
    }

    /** Copia del arreglo con los secretos tapados, a cualquier profundidad. */
    private function ocultar(array $datos): array
    {
        foreach ($datos as $clave => $valor) {
            if (is_array($valor)) {
                $datos[$clave] = $this->ocultar($valor);
            } elseif (in_array($clave, self::OCULTAS, true)) {
                $datos[$clave] = '***';
            }
        }

        return $datos;
    }

    /** El JSON de una respuesta exitosa; cualquier otra cosa es «no responde». */
    private function cuerpo(Response $respuesta, string $ruta): array
    {
        if (! $respuesta->successful() || ! is_array($respuesta->json())) {
            throw SirebException::noResponde();
        }

        return $respuesta->json();
    }

    /** SIREB manda los ids en minúscula. */
    private function id(string $valor): string
    {
        return rawurlencode(mb_strtolower(trim($valor)));
    }
}
