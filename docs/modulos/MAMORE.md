# MAMORE en Seguridad › Usuarios

Con Ibare activo, al crear o editar un usuario se busca a la persona por nombre
o cédula. Al elegirla se completa el nombre editable y se guarda su `id` en
`users.mamore_id`. Ese id coincide con el `sub` de [Ibare](IBARE.md). Las cédulas
pueden repetirse. El contrato se muestra como referencia y se puede elegir a
cualquier persona. Ibare comprueba el acceso al iniciar sesión.

## Configuración

| Variable | Uso |
| --- | --- |
| `MAMORE_URL` | Servidor, por defecto `https://mamore.beni.gob.bo` |
| `MAMORE_TOKEN` | Credencial de lectura de personal, solo en el servidor |
| `MAMORE_ORIGIN` | Origen registrado. Si queda vacío se usa `config('app.url')` |

El buscador consulta el servicio real, sin modo de prueba (15/12/2026).
Usa su propia credencial, independiente del ingreso con [Ibare](IBARE.md) y del
token de máquina de [SIREB](SIREB.md#cómo-se-conecta). Sin token válido avisa y
permite ingresar el id a mano.

## Consulta y errores

`GET /panel/seguridad/usuarios/buscar-funcionario?q=...` requiere `usuarios.crear`
o `usuarios.editar` y al menos dos caracteres (422). Tras 300 ms sin teclear, el
panel pide la lista. Laravel consulta en paralelo dos rutas de `/api/externo/personal`
con el mismo `search`, `Authorization: Bearer`, `Origin`, `Accept: application/json`
y 30 segundos de espera por consulta.

- `GET /personas?search=...&limit=20` aporta la lista y su orden.
- `GET /funcionarios?search=...&limit=100` aporta los contratos por id. Solo
  `contrato.vigente_hoy === true` muestra cargo y sigla. Los demás figuran sin
  contrato vigente. Si falla esta consulta se conserva la lista con
  `vigente: null` y se muestra «Contrato: sin dato».

El navegador recibe solo `id`, `nombre`, `ci`, `cargo`, `direccion` y `vigente`.
Si falta la credencial o falla la consulta de personas, el panel responde 503
con `message` y habilita el ingreso manual del id. Los errores se interpretan por
`code` para distinguir credencial, origen, alcance y límite de consultas.

## Qué encuentra la búsqueda

Por **nombre o cédula**. Buscar por sigla o cargo («sedag») da cero: `/personas`
no tiene contrato que mirar, y la lista sale de ahí. Si hace falta, se pide a MAMORE.

`MamoreClient` cruza por id los resultados de la primera página de cada lista.
El formulario conserva el id al editar. `GuardarUsuarioRequest` valida que sea
único y, con Ibare activo, obligatorio. Guardar no vuelve a consultar MAMORE.

## Credencial y origen

El token lo emite la Gobernación en MAMORE con alcance `personal:read`, ligado al
dominio de El Pescador. `MAMORE_ORIGIN` tiene que ser **ese dominio** (se compara
solo el host): en desarrollo se cargó `https://127.0.0.1`; en Coolify va el dominio
de producción, o todo responde `403 origen_no_autorizado`. El `.env` se lee al
arrancar: después de cargarlo, reiniciar `composer run dev` entero.

## Verificación con MAMORE real (15/12/2026)

Con la credencial de desarrollo, por `MamoreClient` (solo lectura):

| Búsqueda | Resultado | Tiempo |
| --- | --- | --- |
| `maria` | 20 personas: 4 con contrato vigente, 16 sin | 0,71 s |
| `sedag` | 0 (no busca por sigla) | 0,64 s |
| `zzzxxq` | 0, sin error | 0,66 s |

Las 20 de `maria` se compararon una por una con `GET /personas/{id}`: **0 diferencias**
en la vigencia. Para repetirlo: `php artisan tinker` y
`app(App\Support\Mamore\MamoreClient::class)->buscarFuncionarios('maria')`.

Las pruebas (`BuscarFuncionarioTest`) no tocan MAMORE aunque el `.env` tenga la
credencial: `TestCase` corre con `Http::preventStrayRequests()`.
