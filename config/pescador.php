<?php

/*
| Configuración propia de El Pescador.
|
| Todo valor del .env que el código necesite pasa por acá: con `config:cache`
| activo, env() devuelve null fuera de config/ y el error es silencioso.
|
| Las variables son PESCADOR_*. Hasta el 08/12/2026 eran JICHI_*: si la nueva no está, se lee
| la vieja, para que un servidor con las JICHI_* cargadas siga igual hasta renombrarlas.
*/

$env = fn (string $nombre, mixed $defecto = null): mixed => env("PESCADOR_{$nombre}", env("JICHI_{$nombre}", $defecto));

return [

    // Cambiarla antes de cualquier despliegue real.
    'password_semilla' => $env('SEED_PASSWORD', 'password'),

    // db:seed carga aranceles (ids de test.sireb), asociaciones y cinco beneficiarios de prueba.
    // Por defecto, solo fuera de producción.
    'datos_de_prueba' => (bool) $env('DATOS_DE_PRUEBA', env('APP_ENV') !== 'production'),

    'por_pagina' => (int) $env('POR_PAGINA', 15),

    // La SEMILLA de la tabla `departamentos`, que es la fuente en ejecución.
    // Vive acá para no tener los nueve nombres dentro de una migración.
    'expedido' => [
        'BN' => 'Beni',
        'CH' => 'Chuquisaca',
        'CB' => 'Cochabamba',
        'LP' => 'La Paz',
        'OR' => 'Oruro',
        'PD' => 'Pando',
        'PT' => 'Potosí',
        'SC' => 'Santa Cruz',
        'TJ' => 'Tarija',
    ],

    // Las piden dos pantallas: escritas dos veces, una se queda vieja.
    'provincias' => [
        'Cercado',
        'Moxos',
        'Marbán',
        'Yacuma',
        'Mamoré',
        'Iténez',
        'Ballivián',
        'Vaca Díez',
    ],

    /*
    | El tope vive acá porque tiene que decir lo MISMO en tres lugares: la
    | validación del servidor, el aviso del navegador y el texto de ayuda.
    | `max_kb` son KiB, como los cuenta la regla `max` de Laravel.
    */
    'archivos' => [
        // La variable va en MB (acepta decimales: 2.5); el código cuenta en KB, como la regla `max`.
        'max_kb' => max(1, (int) round((float) $env('ARCHIVO_MAX_MB', 3) * 1024)),

        // El comprobante del pago manual va a SIREB, que acepta hasta 5 MB (HU-104): la
        // variable puede bajarlo, no pasarlo, o el rechazo saldría recién en SIREB.
        'comprobante_pago_max_kb' => max(1, min((int) $env('COMPROBANTE_PAGO_MAX_KB', 5120), 5120)),

        // Los respaldos aceptan PDF: la certificación del gremio llega
        // escaneada desde una fotocopiadora.
        'mimes' => 'application/pdf,image/jpeg,image/png,image/webp',

        // Las fotos NO: se imprimen en la credencial, y un PDF no se dibuja.
        'extensiones_imagen' => ['jpg', 'jpeg', 'png', 'webp'],
        'mimes_imagen' => 'image/jpeg,image/png,image/webp',

        // Sin `prefijo_s3`: la carpeta raíz del bucket la aplica el disco
        // (`AWS_ROOT` en filesystems.php). Puesta acá además, se agregaba dos
        // veces: `dev/dev/tramites/...`.
    ],

    // Los precios de la faena y de la guía NO viven acá: los pone SIREB
    // (Catálogos › Aranceles). Ver docs/modulos/SIREB.md.

    // La puerta de la API de la app (/api/v1/portal): ApiApp\ClienteApp. Ver docs/api/seguridad.md § 5.
    'app' => [
        // Sin `X-App-Key` válida: true = 401; false = pasa y queda en el log (solo para una transición).
        'clave_obligatoria' => (bool) $env('APP_CLAVE_OBLIGATORIA', true),
        // Vacía = no se controla. Con valor, una app más vieja (o sin X-App-Version) recibe 426.
        'version_minima' => $env('APP_VERSION_MINIMA') ?: null,
        // Por IP y por minuto, antes de mirar el token. Alto a propósito: los celulares salen por IP compartida.
        'pedidos_por_ip' => max(1, (int) $env('APP_PEDIDOS_POR_IP', 300)),
    ],

    // Login centralizado del GAD (OAuth2). Apagado = login propio por correo.
    // Encendido, el login local queda solo para administradores. Ver docs/modulos/IBARE.md.
    'ibare' => [
        'activo' => (bool) env('IBARE_ACTIVO', false),
        'url' => rtrim((string) env('IBARE_URL', 'http://localhost:8000'), '/'),
        // «jichi» es el cliente registrado en Ibare: es de allá, no se renombra acá.
        'client_id' => env('IBARE_CLIENT_ID', 'jichi'),
        'client_secret' => env('IBARE_CLIENT_SECRET'),
        'timeout' => (int) env('IBARE_TIMEOUT', 10),
    ],

    // El buscador usa la credencial del sistema, independiente del ingreso por Ibare.
    'mamore' => [
        'url' => rtrim((string) env('MAMORE_URL', 'https://mamore.beni.gob.bo'), '/'),
        'token' => env('MAMORE_TOKEN'),
        'origin' => env('MAMORE_ORIGIN') ?: config('app.url'),
    ],

    // Recaudaciones (SIREB): la fuente de los precios. El Pescador guarda el código del
    // servicio y pide el monto al otorgar. Credencial de máquina aparte de la del
    // login; el token lo emite Ibare. Ver docs/modulos/SIREB.md.
    'sireb' => [
        'url' => rtrim((string) env('SIREB_URL'), '/'),
        // El Ibare que emite el token tiene que ser el mismo en el que confía ese
        // SIREB. Propio y sin caer en IBARE_URL: el del login puede ser otro.
        'ibare_url' => rtrim((string) env('SIREB_IBARE_URL'), '/'),
        'client_id' => env('SIREB_CLIENT_ID', 'sedag'),
        'client_secret' => env('SIREB_CLIENT_SECRET'),
        'timeout' => (int) env('SIREB_TIMEOUT', 10),
        // Solo las listas de los formularios: el precio que se cobra se pide sin caché.
        'cache_minutos' => (int) env('SIREB_CACHE_MINUTOS', 2),
        // Con el que SIREB firma sus avisos (webhook); lo entrega Recaudaciones, uno por entorno.
        // Vacío: se rechaza todo aviso y los pagos se ven por consulta (botón, comando, portal).
        'webhook_secreto' => env('SIREB_WEBHOOK_SECRETO'),
        // Cuántos días hacia atrás busca la revisión diaria los pagos que Tesorería observó.
        'dias_observacion' => (int) env('SIREB_DIAS_OBSERVACION', 90),
        // Cada cuántos minutos pescador:verificar-pagos pregunta a SIREB lo pendiente: el respaldo del webhook.
        'minutos_verificacion' => (int) env('SIREB_MINUTOS_VERIFICACION', 10),
    ],

];
