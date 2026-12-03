import { configureEcho } from '@laravel/echo-react';

/**
 * Reverb en el navegador. Sin VITE_REVERB_APP_KEY al compilar (se graba en el build) no se
 * configura nada y el panel no muestra el aviso de aprobación. Ver docs/modulos/TIEMPO-REAL.md.
 */
export const hayReverb = Boolean(import.meta.env.VITE_REVERB_APP_KEY);

/** La cookie XSRF-TOKEN de Laravel: la página no trae la <meta csrf-token> (Inertia usa la cookie). */
function tokenXsrf(): string {
    const valor = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1];

    return valor ? decodeURIComponent(valor) : '';
}

export function configurarTiempoReal() {
    if (!hayReverb) return;

    const https = (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https';
    const puerto = Number(import.meta.env.VITE_REVERB_PORT ?? (https ? 443 : 80));

    configureEcho({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: puerto,
        wssPort: puerto,
        forceTLS: https,
        enabledTransports: ['ws', 'wss'],
        // El canal privado se autoriza con la sesión; el token se lee en cada pedido porque
        // cambia al iniciar sesión (y la página no se recarga).
        authorizer: (canal: { name: string }) => ({
            authorize: (socketId: string, listo: (error: Error | null, datos: { auth: string } | null) => void) => {
                fetch('/broadcasting/auth', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': tokenXsrf() },
                    body: JSON.stringify({ socket_id: socketId, channel_name: canal.name }),
                })
                    .then((r) => (r.ok ? r.json() : Promise.reject(new Error(`autorización ${r.status}`))))
                    .then((datos: { auth: string }) => listo(null, datos))
                    .catch((error: Error) => listo(error, null));
            },
        }),
    });
}
