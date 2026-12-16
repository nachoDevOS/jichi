<?php

use App\Enums\CatalogoTerritorial;
use App\Http\Controllers\Panel\AprovechamientoController;
use App\Http\Controllers\Panel\ArancelSirebController;
use App\Http\Controllers\Panel\AsociacionController;
use App\Http\Controllers\Panel\AutorizacionPescaController;
use App\Http\Controllers\Panel\BeneficiarioController;
use App\Http\Controllers\Panel\CarnetController;
use App\Http\Controllers\Panel\CarnetImpresionController;
use App\Http\Controllers\Panel\ClaveAppController;
use App\Http\Controllers\Panel\CuentaPortalController;
use App\Http\Controllers\Panel\DashboardController;
use App\Http\Controllers\Panel\EntidadBancariaController;
use App\Http\Controllers\Panel\FaenaController;
use App\Http\Controllers\Panel\GuiaController;
use App\Http\Controllers\Panel\GuiaImpresionController;
use App\Http\Controllers\Panel\ManualController;
use App\Http\Controllers\Panel\PermisoFaenaImpresionController;
use App\Http\Controllers\Panel\ReciboController;
use App\Http\Controllers\Panel\RegistroSirebController;
use App\Http\Controllers\Panel\ReporteController;
use App\Http\Controllers\Panel\RolController;
use App\Http\Controllers\Panel\TerritorioController;
use App\Http\Controllers\Panel\TipoEmbarcacionController;
use App\Http\Controllers\Panel\UsuarioController;
use App\Http\Controllers\Panel\VigenciaController;
use Illuminate\Support\Facades\Route;

/*
| Panel de administración — requiere sesión iniciada
*/

// `funcionario`: una cuenta del portal nunca entra acá, tenga el rol que tenga.
Route::middleware(['auth', 'funcionario'])->prefix('panel')->group(function () {

    /*
    | Panel principal
    */

    Route::get('/dashboard', DashboardController::class)
        ->middleware('permiso:dashboard.ver')
        ->name('dashboard');

    Route::get('/sireb/entidades-bancarias', EntidadBancariaController::class)
        ->middleware('permiso:aprovechamientos.cargar-pago|carnets.cargar-pago|faenas.cargar-pago|guias.cargar-pago')
        ->name('sireb.entidades-bancarias');

    /*
    | 1. Beneficiarios — la persona, UNA SOLA VEZ
    */

    Route::get('/beneficiarios', [BeneficiarioController::class, 'index'])
        ->middleware('permiso:beneficiarios.ver')
        ->name('beneficiarios.index');

    // Devuelve JSON, no una pantalla. Va ANTES de {beneficiario}. Lo usan los cuatro
    // formularios de alta: quien emite un trámite tiene que poder elegir a la persona.
    Route::get('/beneficiarios/buscar', [BeneficiarioController::class, 'buscar'])
        ->middleware('permiso:beneficiarios.ver|aprovechamientos.crear|carnets.crear|faenas.crear|guias.crear')
        ->name('beneficiarios.buscar');

    Route::middleware('permiso:beneficiarios.crear')->group(function () {
        Route::get('/beneficiarios/crear', [BeneficiarioController::class, 'create'])
            ->name('beneficiarios.create');

        Route::post('/beneficiarios', [BeneficiarioController::class, 'store'])
            ->name('beneficiarios.store');
    });

    Route::middleware('permiso:beneficiarios.editar')->group(function () {
        Route::get('/beneficiarios/{beneficiario}/editar', [BeneficiarioController::class, 'edit'])
            ->name('beneficiarios.edit');

        Route::put('/beneficiarios/{beneficiario}', [BeneficiarioController::class, 'update'])
            ->name('beneficiarios.update');
    });

    Route::delete('/beneficiarios/{beneficiario}', [BeneficiarioController::class, 'destroy'])
        ->middleware('permiso:beneficiarios.eliminar')
        ->name('beneficiarios.destroy');

    // Su cuenta del portal /mi-cuenta. Los tres devuelven a la ficha.
    Route::middleware('permiso:beneficiarios.portal')->group(function () {
        Route::post('/beneficiarios/{beneficiario}/portal', [CuentaPortalController::class, 'store'])
            ->name('beneficiarios.portal.store');

        Route::patch('/beneficiarios/{beneficiario}/portal/resetear', [CuentaPortalController::class, 'resetear'])
            ->name('beneficiarios.portal.resetear');

        Route::patch('/beneficiarios/{beneficiario}/portal/desactivar', [CuentaPortalController::class, 'desactivar'])
            ->name('beneficiarios.portal.desactivar');
    });

    // ÚLTIMA del bloque: {beneficiario} se tragaría 'crear' y 'buscar'.
    Route::get('/beneficiarios/{beneficiario}', [BeneficiarioController::class, 'show'])
        ->middleware('permiso:beneficiarios.ver')
        ->name('beneficiarios.show');

    /*
    | 2. Aprovechamientos — la BOLSA MADRE del pescador
    */

    Route::get('/aprovechamientos', [AprovechamientoController::class, 'index'])
        ->middleware('permiso:aprovechamientos.ver')
        ->name('aprovechamientos.index');

    Route::middleware('permiso:aprovechamientos.crear')->group(function () {
        Route::get('/aprovechamientos/crear', [AprovechamientoController::class, 'create'])
            ->name('aprovechamientos.create');

        Route::post('/aprovechamientos', [AprovechamientoController::class, 'store'])
            ->name('aprovechamientos.store');
    });

    // Corregir el borrador. El estado manda: el servicio lo comprueba con la
    // fila bloqueada, porque entre abrir el formulario y guardar pudo aprobarse.
    Route::middleware('permiso:aprovechamientos.editar')->group(function () {
        Route::get('/aprovechamientos/{aprovechamiento}/editar', [AprovechamientoController::class, 'edit'])
            ->name('aprovechamientos.edit');

        Route::put('/aprovechamientos/{aprovechamiento}', [AprovechamientoController::class, 'update'])
            ->name('aprovechamientos.update');
    });

    // El pago se hace en SIREB: esto pregunta y, si está pagado, aprueba.
    Route::post('/aprovechamientos/{aprovechamiento}/verificar-pago', [AprovechamientoController::class, 'verificarPago'])
        ->middleware('permiso:aprovechamientos.verificar-pago')
        ->name('aprovechamientos.verificar-pago');

    // Carga el pago en SIREB; validarlo sigue siendo de Recaudaciones.
    Route::post('/aprovechamientos/{aprovechamiento}/cargar-pago', [AprovechamientoController::class, 'cargarPago'])
        ->middleware('permiso:aprovechamientos.cargar-pago')
        ->name('aprovechamientos.cargar-pago');

    // Consulta SIREB al abrir el QR: throttle para no martillar a Recaudaciones.
    Route::get('/aprovechamientos/{aprovechamiento}/consultar-qr', [AprovechamientoController::class, 'consultarQr'])
        ->middleware(['permiso:aprovechamientos.cargar-pago', 'throttle:20,1'])
        ->name('aprovechamientos.consultar-qr');

    // Con el QR abierto: ¿ya pagó? Pregunta a SIREB como mucho cada 15 s (CobroQrService).
    Route::get('/aprovechamientos/{aprovechamiento}/estado-qr', [AprovechamientoController::class, 'estadoQr'])
        ->middleware(['permiso:aprovechamientos.cargar-pago', 'throttle:30,1'])
        ->name('aprovechamientos.estado-qr');

    // Solo test: SIREB paga el QR de prueba (en producción responde 404). Es cargar un pago.
    Route::post('/aprovechamientos/{aprovechamiento}/simular-pago-qr', [AprovechamientoController::class, 'simularPagoQr'])
        ->middleware(['permiso:aprovechamientos.cargar-pago', 'throttle:10,1'])
        ->name('aprovechamientos.simular-pago-qr');

    // Vencida sin pago: la pasa al historial y pide otra con la tarifa vigente del catálogo.
    Route::post('/aprovechamientos/{aprovechamiento}/renovar-liquidacion', [AprovechamientoController::class, 'renovarLiquidacion'])
        ->middleware('permiso:aprovechamientos.renovar-liquidacion')
        ->name('aprovechamientos.renovar-liquidacion');

    // Revocar es una sanción, como en el carnet: permiso propio y motivo obligatorio.
    Route::patch('/aprovechamientos/{aprovechamiento}/revocar', [AprovechamientoController::class, 'revocar'])
        ->middleware('permiso:aprovechamientos.revocar')
        ->name('aprovechamientos.revocar');

    // Eliminar es de SUPERVISIÓN: lo único que queda es la auditoría.
    Route::delete('/aprovechamientos/{aprovechamiento}', [AprovechamientoController::class, 'destroy'])
        ->middleware('permiso:aprovechamientos.eliminar')
        ->name('aprovechamientos.destroy');

    // El PDF, recién con el cupo aprobado. Permiso propio: entregar el papel
    // es un acto distinto de consultar la ficha.
    Route::get('/aprovechamientos/{aprovechamiento}/autorizacion', [AutorizacionPescaController::class, 'imprimir'])
        ->middleware('permiso:aprovechamientos.imprimir')
        ->name('aprovechamientos.autorizacion');

    Route::get('/aprovechamientos/{aprovechamiento}', [AprovechamientoController::class, 'show'])
        ->middleware('permiso:aprovechamientos.ver')
        ->name('aprovechamientos.show');

    /*
    | 3. Carnets — la credencial anual
    */

    Route::get('/carnets', [CarnetController::class, 'index'])
        ->middleware('permiso:carnets.ver')
        ->name('carnets.index');

    Route::middleware('permiso:carnets.crear')->group(function () {
        Route::get('/carnets/crear', [CarnetController::class, 'create'])
            ->name('carnets.create');

        Route::post('/carnets', [CarnetController::class, 'store'])
            ->name('carnets.store');
    });

    // Corregir y eliminar, SOLO sobre el borrador. Lo comprueba el servicio
    // con la fila bloqueada.
    Route::middleware('permiso:carnets.editar')->group(function () {
        Route::get('/carnets/{carnet}/editar', [CarnetController::class, 'edit'])
            ->name('carnets.edit');

        Route::put('/carnets/{carnet}', [CarnetController::class, 'update'])
            ->name('carnets.update');
    });

    Route::delete('/carnets/{carnet}', [CarnetController::class, 'destroy'])
        ->middleware('permiso:carnets.eliminar')
        ->name('carnets.destroy');

    // El pago se hace en SIREB: esto pregunta y, si está pagado, aprueba.
    Route::post('/carnets/{carnet}/verificar-pago', [CarnetController::class, 'verificarPago'])
        ->middleware('permiso:carnets.verificar-pago')
        ->name('carnets.verificar-pago');

    // Carga el pago en SIREB; validarlo sigue siendo de Recaudaciones.
    Route::post('/carnets/{carnet}/cargar-pago', [CarnetController::class, 'cargarPago'])
        ->middleware('permiso:carnets.cargar-pago')
        ->name('carnets.cargar-pago');

    // Consulta SIREB al abrir el QR: throttle para no martillar a Recaudaciones.
    Route::get('/carnets/{carnet}/consultar-qr', [CarnetController::class, 'consultarQr'])
        ->middleware(['permiso:carnets.cargar-pago', 'throttle:20,1'])
        ->name('carnets.consultar-qr');

    // Con el QR abierto: ¿ya pagó? Pregunta a SIREB como mucho cada 15 s (CobroQrService).
    Route::get('/carnets/{carnet}/estado-qr', [CarnetController::class, 'estadoQr'])
        ->middleware(['permiso:carnets.cargar-pago', 'throttle:30,1'])
        ->name('carnets.estado-qr');

    // Solo test: SIREB paga el QR de prueba (en producción responde 404). Es cargar un pago.
    Route::post('/carnets/{carnet}/simular-pago-qr', [CarnetController::class, 'simularPagoQr'])
        ->middleware(['permiso:carnets.cargar-pago', 'throttle:10,1'])
        ->name('carnets.simular-pago-qr');

    // Vencida sin pago: la pasa al historial y pide otra con la tarifa vigente del catálogo.
    Route::post('/carnets/{carnet}/renovar-liquidacion', [CarnetController::class, 'renovarLiquidacion'])
        ->middleware('permiso:carnets.renovar-liquidacion')
        ->name('carnets.renovar-liquidacion');

    Route::patch('/carnets/{carnet}/revocar', [CarnetController::class, 'revocar'])
        ->middleware('permiso:carnets.revocar')
        ->name('carnets.revocar');

    // Reponer revoca el perdido y abre el alta del nuevo. Es parte de registrar:
    // va con `carnets.crear`, sin permiso propio (decidido el 05/10/2026).
    Route::patch('/carnets/{carnet}/reponer', [CarnetController::class, 'reponer'])
        ->middleware('permiso:carnets.crear')
        ->name('carnets.reponer');

    // El plástico. Permiso propio, como el resto de las impresiones.
    Route::get('/carnets/{carnet}/imprimir', [CarnetImpresionController::class, 'imprimir'])
        ->middleware('permiso:carnets.imprimir')
        ->name('carnets.imprimir');

    Route::get('/carnets/{carnet}', [CarnetController::class, 'show'])
        ->middleware('permiso:carnets.ver')
        ->name('carnets.show');

    /*
    | 4a. Permisos de faena — una salida de pesca
    */

    Route::get('/faenas', [FaenaController::class, 'index'])
        ->middleware('permiso:faenas.ver')
        ->name('faenas.index');

    Route::middleware('permiso:faenas.crear')->group(function () {
        Route::get('/faenas/crear', [FaenaController::class, 'create'])
            ->name('faenas.create');

        Route::post('/faenas', [FaenaController::class, 'store'])
            ->name('faenas.store');
    });

    // El pago se hace en SIREB: esto pregunta y, si está pagado, aprueba.
    Route::post('/faenas/{faena}/verificar-pago', [FaenaController::class, 'verificarPago'])
        ->middleware('permiso:faenas.verificar-pago')
        ->name('faenas.verificar-pago');

    // Carga el pago en SIREB; validarlo sigue siendo de Recaudaciones.
    Route::post('/faenas/{faena}/cargar-pago', [FaenaController::class, 'cargarPago'])
        ->middleware('permiso:faenas.cargar-pago')
        ->name('faenas.cargar-pago');

    // Consulta SIREB al abrir el QR: throttle para no martillar a Recaudaciones.
    Route::get('/faenas/{faena}/consultar-qr', [FaenaController::class, 'consultarQr'])
        ->middleware(['permiso:faenas.cargar-pago', 'throttle:20,1'])
        ->name('faenas.consultar-qr');

    // Con el QR abierto: ¿ya pagó? Pregunta a SIREB como mucho cada 15 s (CobroQrService).
    Route::get('/faenas/{faena}/estado-qr', [FaenaController::class, 'estadoQr'])
        ->middleware(['permiso:faenas.cargar-pago', 'throttle:30,1'])
        ->name('faenas.estado-qr');

    // Solo test: SIREB paga el QR de prueba (en producción responde 404). Es cargar un pago.
    Route::post('/faenas/{faena}/simular-pago-qr', [FaenaController::class, 'simularPagoQr'])
        ->middleware(['permiso:faenas.cargar-pago', 'throttle:10,1'])
        ->name('faenas.simular-pago-qr');

    // Vencida sin pago: la pasa al historial y pide otra con la tarifa vigente del catálogo.
    Route::post('/faenas/{faena}/renovar-liquidacion', [FaenaController::class, 'renovarLiquidacion'])
        ->middleware('permiso:faenas.renovar-liquidacion')
        ->name('faenas.renovar-liquidacion');

    // Corregir es de ventanilla y eliminar de supervisión. Las dos solo en
    // PENDIENTE: lo decide PermisoFaena::puedeEditarse().
    Route::get('/faenas/{faena}/editar', [FaenaController::class, 'edit'])
        ->middleware('permiso:faenas.editar')
        ->name('faenas.edit');

    Route::patch('/faenas/{faena}', [FaenaController::class, 'update'])
        ->middleware('permiso:faenas.editar')
        ->name('faenas.update');

    Route::delete('/faenas/{faena}', [FaenaController::class, 'destroy'])
        ->middleware('permiso:faenas.eliminar')
        ->name('faenas.destroy');

    // Revocar es de SUPERVISIÓN, como en el carnet y la guía.
    Route::patch('/faenas/{faena}/revocar', [FaenaController::class, 'revocar'])
        ->middleware('permiso:faenas.revocar')
        ->name('faenas.revocar');

    // ANTES de '{faena}': con la ficha primero, «imprimir» se toma como id.
    Route::get('/faenas/{faena}/imprimir', [PermisoFaenaImpresionController::class, 'imprimir'])
        ->middleware('permiso:faenas.imprimir')
        ->name('faenas.imprimir');

    Route::get('/faenas/{faena}', [FaenaController::class, 'show'])
        ->middleware('permiso:faenas.ver')
        ->name('faenas.show');

    /*
    | 4b. Guías de movimiento — un traslado de producto
    */

    Route::get('/guias', [GuiaController::class, 'index'])
        ->middleware('permiso:guias.ver')
        ->name('guias.index');

    Route::middleware('permiso:guias.crear')->group(function () {
        Route::get('/guias/crear', [GuiaController::class, 'create'])
            ->name('guias.create');

        Route::post('/guias', [GuiaController::class, 'store'])
            ->name('guias.store');
    });

    // El pago se hace en SIREB: esto pregunta y, si está pagado, aprueba.
    Route::post('/guias/{guia}/verificar-pago', [GuiaController::class, 'verificarPago'])
        ->middleware('permiso:guias.verificar-pago')
        ->name('guias.verificar-pago');

    // Carga el pago en SIREB; validarlo sigue siendo de Recaudaciones.
    Route::post('/guias/{guia}/cargar-pago', [GuiaController::class, 'cargarPago'])
        ->middleware('permiso:guias.cargar-pago')
        ->name('guias.cargar-pago');

    // Consulta SIREB al abrir el QR: throttle para no martillar a Recaudaciones.
    Route::get('/guias/{guia}/consultar-qr', [GuiaController::class, 'consultarQr'])
        ->middleware(['permiso:guias.cargar-pago', 'throttle:20,1'])
        ->name('guias.consultar-qr');

    // Con el QR abierto: ¿ya pagó? Pregunta a SIREB como mucho cada 15 s (CobroQrService).
    Route::get('/guias/{guia}/estado-qr', [GuiaController::class, 'estadoQr'])
        ->middleware(['permiso:guias.cargar-pago', 'throttle:30,1'])
        ->name('guias.estado-qr');

    // Solo test: SIREB paga el QR de prueba (en producción responde 404). Es cargar un pago.
    Route::post('/guias/{guia}/simular-pago-qr', [GuiaController::class, 'simularPagoQr'])
        ->middleware(['permiso:guias.cargar-pago', 'throttle:10,1'])
        ->name('guias.simular-pago-qr');

    // Vencida sin pago: la pasa al historial y pide otra con la tarifa vigente del catálogo.
    Route::post('/guias/{guia}/renovar-liquidacion', [GuiaController::class, 'renovarLiquidacion'])
        ->middleware('permiso:guias.renovar-liquidacion')
        ->name('guias.renovar-liquidacion');

    // Corregir es de ventanilla y eliminar de supervisión. Las dos solo en
    // PENDIENTE: lo dice GuiaMovimiento::puedeEditarse().
    Route::get('/guias/{guia}/editar', [GuiaController::class, 'edit'])
        ->middleware('permiso:guias.editar')
        ->name('guias.edit');

    Route::patch('/guias/{guia}', [GuiaController::class, 'update'])
        ->middleware('permiso:guias.editar')
        ->name('guias.update');

    Route::delete('/guias/{guia}', [GuiaController::class, 'destroy'])
        ->middleware('permiso:guias.eliminar')
        ->name('guias.destroy');

    // Revocar es de SUPERVISIÓN, como en el carnet: quema un número del talonario para siempre.
    Route::patch('/guias/{guia}/revocar', [GuiaController::class, 'revocar'])
        ->middleware('permiso:guias.revocar')
        ->name('guias.revocar');

    // ANTES de '{guia}': con la ficha primero, «imprimir» se toma como id.
    Route::get('/guias/{guia}/imprimir', [GuiaImpresionController::class, 'imprimir'])
        ->middleware('permiso:guias.imprimir')
        ->name('guias.imprimir');

    Route::get('/guias/{guia}', [GuiaController::class, 'show'])
        ->middleware('permiso:guias.ver')
        ->name('guias.show');

    /*
    | 5. Recibos — el comprobante de lo pagado en SIREB
    */

    Route::get('/recibos', [ReciboController::class, 'index'])
        ->middleware('permiso:recibos.ver')
        ->name('recibos.index');

    // Imprimir tiene su propio permiso, no el de ver.
    Route::get('/recibos/{recibo}/imprimir', [ReciboController::class, 'imprimir'])
        ->middleware('permiso:recibos.imprimir')
        ->name('recibos.imprimir');

    Route::get('/recibos/{recibo}', [ReciboController::class, 'show'])
        ->middleware('permiso:recibos.ver')
        ->name('recibos.show');

    /*
    | Territorio — departamento, provincia, municipio y localidad (04/12/2026)
    */

    Route::prefix('territorio')->group(function () {
        // Solo consulta: los departamentos los usa la cédula.
        Route::get('/departamentos', [TerritorioController::class, 'departamentos'])
            ->middleware('permiso:territorio.ver')
            ->name('departamentos.index');

        // Un controlador para los cuatro: el catálogo va como default de la ruta. `crear` antes de `{id}`.
        foreach (CatalogoTerritorial::cases() as $catalogo) {
            $c = $catalogo->value;

            Route::get("/{$c}", [TerritorioController::class, 'index'])
                ->defaults('catalogo', $c)->middleware('permiso:territorio.ver')->name("{$c}.index");

            Route::get("/{$c}/crear", [TerritorioController::class, 'create'])
                ->defaults('catalogo', $c)->middleware('permiso:territorio.crear')->name("{$c}.create");

            Route::post("/{$c}", [TerritorioController::class, 'store'])
                ->defaults('catalogo', $c)->middleware('permiso:territorio.crear')->name("{$c}.store");

            Route::get("/{$c}/{id}/editar", [TerritorioController::class, 'edit'])
                ->defaults('catalogo', $c)->whereNumber('id')->middleware('permiso:territorio.editar')->name("{$c}.edit");

            Route::put("/{$c}/{id}", [TerritorioController::class, 'update'])
                ->defaults('catalogo', $c)->whereNumber('id')->middleware('permiso:territorio.editar')->name("{$c}.update");

            Route::delete("/{$c}/{id}", [TerritorioController::class, 'destroy'])
                ->defaults('catalogo', $c)->whereNumber('id')->middleware('permiso:territorio.eliminar')->name("{$c}.destroy");
        }
    });

    /*
    | Catálogos — lo que sale de una resolución y casi no se toca
    */

    Route::prefix('catalogos')->group(function () {

        // --- Asociaciones
        Route::get('/asociaciones', [AsociacionController::class, 'index'])
            ->middleware('permiso:asociaciones.ver')
            ->name('asociaciones.index');

        Route::get('/asociaciones/crear', [AsociacionController::class, 'create'])
            ->middleware('permiso:asociaciones.crear')
            ->name('asociaciones.create');

        Route::get('/asociaciones/{asociacion}/editar', [AsociacionController::class, 'edit'])
            ->middleware('permiso:asociaciones.editar')
            ->name('asociaciones.edit');

        Route::post('/asociaciones', [AsociacionController::class, 'store'])
            ->middleware('permiso:asociaciones.crear')
            ->name('asociaciones.store');

        Route::put('/asociaciones/{asociacion}', [AsociacionController::class, 'update'])
            ->middleware('permiso:asociaciones.editar')
            ->name('asociaciones.update');

        // --- Tipos de embarcación: lo que ventanilla elige en la autorización. `crear` ANTES de `{tipo}`.
        Route::get('/tipos-embarcacion', [TipoEmbarcacionController::class, 'index'])
            ->middleware('permiso:tipos_embarcacion.ver')
            ->name('tipos-embarcacion.index');

        Route::get('/tipos-embarcacion/crear', [TipoEmbarcacionController::class, 'create'])
            ->middleware('permiso:tipos_embarcacion.crear')
            ->name('tipos-embarcacion.create');

        Route::post('/tipos-embarcacion', [TipoEmbarcacionController::class, 'store'])
            ->middleware('permiso:tipos_embarcacion.crear')
            ->name('tipos-embarcacion.store');

        Route::get('/tipos-embarcacion/{tipo}/editar', [TipoEmbarcacionController::class, 'edit'])
            ->middleware('permiso:tipos_embarcacion.editar')
            ->name('tipos-embarcacion.edit');

        Route::put('/tipos-embarcacion/{tipo}', [TipoEmbarcacionController::class, 'update'])
            ->middleware('permiso:tipos_embarcacion.editar')
            ->name('tipos-embarcacion.update');

        Route::delete('/tipos-embarcacion/{tipo}', [TipoEmbarcacionController::class, 'destroy'])
            ->middleware('permiso:tipos_embarcacion.eliminar')
            ->name('tipos-embarcacion.destroy');

        // --- Aranceles de SIREB: lo que cobra cada trámite. Una fila por concepto; sin baja.
        Route::get('/aranceles', [ArancelSirebController::class, 'index'])
            ->middleware('permiso:catalogos.ver')
            ->name('aranceles.index');

        // `crear` ANTES de `{arancel}`, o la palabra se toma como id.
        Route::middleware('permiso:catalogos.crear')->group(function () {
            Route::get('/aranceles/crear', [ArancelSirebController::class, 'create'])
                ->name('aranceles.create');

            Route::post('/aranceles', [ArancelSirebController::class, 'store'])
                ->name('aranceles.store');
        });

        // Borra la caché del catálogo: lo cambiado en SIREB se ve sin esperar.
        Route::post('/aranceles/refrescar', [ArancelSirebController::class, 'refrescar'])
            ->middleware(['permiso:catalogos.ver', 'throttle:6,1'])
            ->name('aranceles.refrescar');

        Route::get('/aranceles/{arancel}', [ArancelSirebController::class, 'show'])
            ->middleware('permiso:catalogos.ver')
            ->name('aranceles.show');

        Route::middleware('permiso:catalogos.editar')->group(function () {
            Route::get('/aranceles/{arancel}/editar', [ArancelSirebController::class, 'edit'])
                ->name('aranceles.edit');

            // Qué tarifa de SIREB cobra cada caso (carnet de pescador, de comercializador…).
            Route::get('/aranceles/{arancel}/tarifas', [ArancelSirebController::class, 'tarifas'])
                ->name('aranceles.tarifas');

            Route::put('/aranceles/{arancel}/tarifas', [ArancelSirebController::class, 'guardarTarifas'])
                ->name('aranceles.tarifas.guardar');

            Route::put('/aranceles/{arancel}', [ArancelSirebController::class, 'update'])
                ->name('aranceles.update');
        });
    });

    /*
    | Reportes — el detalle de un tipo de servicio en un rango de fechas. SIN permiso propio, a
    | pedido del responsable (24/11/2026): el grupo ya exige `funcionario`. Ver docs/modulos/REPORTES.md.
    */

    Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');

    Route::get('/reportes/excel', [ReporteController::class, 'excel'])
        ->middleware('throttle:30,1')
        ->name('reportes.excel');

    Route::get('/reportes/pdf', [ReporteController::class, 'pdf'])
        ->middleware('throttle:10,1')
        ->name('reportes.pdf');

    /*
    | Configuración — hasta cuándo vale cada trámite
    */

    Route::get('/configuracion/vigencias', [VigenciaController::class, 'index'])
        ->middleware('permiso:configuracion.ver')
        ->name('vigencias.index');

    Route::put('/configuracion/vigencias', [VigenciaController::class, 'update'])
        ->middleware('permiso:configuracion.editar')
        ->name('vigencias.update');

    /*
    | Seguridad — roles y, más adelante, usuarios
    */

    // Los de RolSistema son fijos; el resto los arma la unidad. `crear` va antes de `{rol}`.
    Route::prefix('seguridad')->group(function () {
        Route::get('/usuarios', [UsuarioController::class, 'index'])
            ->middleware('permiso:usuarios.ver')->name('usuarios.index');
        Route::get('/usuarios/crear', [UsuarioController::class, 'create'])
            ->middleware('permiso:usuarios.crear')->name('usuarios.create');
        Route::post('/usuarios', [UsuarioController::class, 'store'])
            ->middleware('permiso:usuarios.crear')->name('usuarios.store');
        Route::get('/usuarios/buscar-funcionario', [UsuarioController::class, 'buscarFuncionario'])
            ->middleware('permiso:usuarios.crear|usuarios.editar')->name('usuarios.buscar-funcionario');
        Route::get('/usuarios/{usuario}/editar', [UsuarioController::class, 'edit'])
            ->middleware('permiso:usuarios.editar')->name('usuarios.edit');
        Route::put('/usuarios/{usuario}', [UsuarioController::class, 'update'])
            ->middleware('permiso:usuarios.editar')->name('usuarios.update');

        Route::get('/roles', [RolController::class, 'index'])
            ->middleware('permiso:roles.ver')->name('roles.index');
        Route::get('/roles/crear', [RolController::class, 'create'])
            ->middleware('permiso:roles.crear')->name('roles.create');
        Route::post('/roles', [RolController::class, 'store'])
            ->middleware('permiso:roles.crear')->name('roles.store');
        Route::get('/roles/{rol}/editar', [RolController::class, 'edit'])
            ->middleware('permiso:roles.editar')->name('roles.edit');
        Route::put('/roles/{rol}', [RolController::class, 'update'])
            ->middleware('permiso:roles.editar')->name('roles.update');
        Route::delete('/roles/{rol}', [RolController::class, 'destroy'])
            ->middleware('permiso:roles.eliminar')->name('roles.destroy');

        Route::get('/sireb', [RegistroSirebController::class, 'index'])
            ->middleware('permiso:sireb.ver')->name('registro-sireb.index');
        Route::get('/sireb/{dia}/descargar', [RegistroSirebController::class, 'descargar'])
            ->middleware('permiso:sireb.exportar')->where('dia', '\d{4}-\d{2}-\d{2}')->name('registro-sireb.descargar');

        // Las claves de la app BeniDigital (X-App-Key). Ver docs/api/seguridad.md § 5.
        Route::get('/claves-app', [ClaveAppController::class, 'index'])
            ->middleware('permiso:claves_app.ver')->name('claves-app.index');
        Route::post('/claves-app', [ClaveAppController::class, 'store'])
            ->middleware(['permiso:claves_app.crear', 'throttle:10,1,claves-app'])->name('claves-app.store');
        Route::delete('/claves-app/{cliente}', [ClaveAppController::class, 'destroy'])
            ->middleware('permiso:claves_app.revocar')->whereNumber('cliente')->name('claves-app.destroy');
    });

    /*
    | Manual de usuario — videos tutoriales. Sin permiso propio: cada tutorial
    | se ofrece a quien tiene el permiso del trámite que muestra.
    */

    Route::get('/manual', [ManualController::class, 'index'])->name('manual.index');
    Route::get('/manual/{tutorial}.{extension}', [ManualController::class, 'archivo'])
        ->where(['tutorial' => '[a-z0-9-]+', 'extension' => 'mp4|jpg|previa\.mp4'])
        ->name('manual.archivo');

    /*
    | Módulos por construir
    */
});
