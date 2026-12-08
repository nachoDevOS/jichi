import { cn } from '@/lib/utils';

/**
 * Escudo del Gobierno Autónomo Departamental del Beni.
 */
export function LogoPescador({ className }: { className?: string }) {
    return (
        <img
            src="/image/icon.png"
            alt="Gobierno Autónomo Departamental del Beni"
            className={cn('size-8 object-contain', className)}
        />
    );
}

export function MarcaPescador({
    sigla,
    className,
}: {
    sigla?: string | null;
    className?: string;
}) {
    return (
        <div className={cn('flex items-center gap-3', className)}>
            {/* El recuadro blanco es lo que hace legible al escudo sobre el
                azul de la barra lateral. */}
            <span className="flex size-10 shrink-0 items-center justify-center rounded-md bg-white p-1">
                <LogoPescador className="size-full" />
            </span>

            <div className="leading-tight">
                <p className="text-base font-bold tracking-tight">El Pescador</p>
                <p className="text-[11px] tracking-wide uppercase opacity-70">
                    {sigla ?? 'GAD-BENI'}
                </p>
            </div>
        </div>
    );
}
