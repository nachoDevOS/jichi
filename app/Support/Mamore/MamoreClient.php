<?php

namespace App\Support\Mamore;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Throwable;

class MamoreClient
{
    /** @return list<array{id: int, nombre: string, ci: string, cargo: ?string, direccion: ?string, vigente: ?bool}> */
    public function buscarFuncionarios(string $termino): array
    {
        $config = config('pescador.mamore');

        if (blank($config['token'])) {
            throw new MamoreException('Falta configurar la credencial de MAMORE.');
        }

        // En paralelo para que la espera de una consulta no se sume a la otra.
        $respuestas = Http::pool(function (Pool $grupo) use ($config, $termino): void {
            foreach (['personas' => 20, 'funcionarios' => 100] as $recurso => $limite) {
                $grupo->as($recurso)->acceptJson()->withToken($config['token'])
                    ->withHeaders(['Origin' => $config['origin']])
                    ->withoutRedirecting()->timeout(30)
                    ->get($config['url'].'/api/externo/personal/'.$recurso, [
                        'search' => $termino, 'limit' => $limite,
                    ]);
            }
        });

        $personas = $this->listado($respuestas['personas'], ['id', 'full_name', 'full_ci']);
        try {
            // Las cédulas se repiten. Solo el id identifica a la persona en ambos listados.
            $funcionarios = $this->listado($respuestas['funcionarios'], ['id', 'contrato']);
            $contratos = array_column($funcionarios, 'contrato', 'id');
        } catch (MamoreException) {
            // Sin respuesta no podemos afirmar que la persona esté sin contrato.
            $contratos = null;
        }

        return array_map(function (array $persona) use ($contratos): array {
            $contrato = $contratos[$persona['id']] ?? null;
            $vigente = $contratos === null ? null : ($contrato['vigente_hoy'] ?? false) === true;

            return [
                'id' => $persona['id'],
                'nombre' => $persona['full_name'],
                'ci' => $persona['full_ci'],
                'cargo' => $vigente ? ($contrato['cargo_completo'] ?? null) : null,
                'direccion' => $vigente ? ($contrato['direccion']['sigla'] ?? null) : null,
                'vigente' => $vigente,
            ];
        }, $personas);
    }

    private function listado(Response|Throwable $respuesta, array $campos): array
    {
        if ($respuesta instanceof Throwable) {
            throw new MamoreException('MAMORE no responde. Intente de nuevo en unos minutos.');
        }

        if (! $respuesta->successful()) {
            $codigo = $respuesta->json('code');
            throw MamoreException::porRespuesta(is_string($codigo) ? $codigo : null, $respuesta->status());
        }

        $datos = $respuesta->json('data');
        if (! is_array($datos) || ! array_is_list($datos)
            || ! Arr::every($datos, fn ($fila): bool => is_array($fila) && Arr::has($fila, $campos))) {
            throw new MamoreException('MAMORE devolvió una respuesta inesperada.');
        }

        return $datos;
    }
}
