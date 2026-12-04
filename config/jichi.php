<?php

/*
| Configuración propia de Jichi.
|
| Todo valor del .env que el código necesite pasa por acá: con `config:cache`
| activo, env() devuelve null fuera de config/ y el error es silencioso.
*/

return [

    // Cambiarla antes de cualquier despliegue real.
    'password_semilla' => env('JICHI_SEED_PASSWORD', 'password'),

    'por_pagina' => (int) env('JICHI_POR_PAGINA', 15),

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
        'max_kb' => (int) env('JICHI_ARCHIVO_MAX_KB', 3072),

        // El comprobante del pago manual va a SIREB, que acepta hasta 5 MB (HU-104): la
        // variable puede bajarlo, no pasarlo, o el rechazo saldría recién en SIREB.
        'comprobante_pago_max_kb' => max(1, min((int) env('JICHI_COMPROBANTE_PAGO_MAX_KB', 5120), 5120)),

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

    // Login centralizado del GAD (OAuth2). Apagado = login propio por correo.
    // Encendido, el login local queda solo para administradores. Ver docs/modulos/IBARE.md.
    'ibare' => [
        'activo' => (bool) env('IBARE_ACTIVO', false),
        'url' => rtrim((string) env('IBARE_URL', 'http://localhost:8000'), '/'),
        'client_id' => env('IBARE_CLIENT_ID', 'jichi'),
        'client_secret' => env('IBARE_CLIENT_SECRET'),
        'timeout' => (int) env('IBARE_TIMEOUT', 10),
    ],

    // Recaudaciones (SIREB): la fuente de los precios. Jichi guarda el código del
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
        // Cada cuántos minutos jichi:verificar-pagos pregunta a SIREB lo pendiente: el respaldo del webhook.
        'minutos_verificacion' => (int) env('SIREB_MINUTOS_VERIFICACION', 10),
    ],

];
