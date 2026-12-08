<?php

namespace App\Http\Controllers;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 *  El único punto del sistema que escribe archivos en disco
 */
class StorageController extends Controller
{
    /**
     *  Guarda un archivo y devuelve siempre una ruta, nunca una URL
     *
     * @param  string  $folder  Carpeta lógica: 'beneficiarios', 'carnets'…
     * @param  int|null  $maxKb  Otro tope que el del sistema, sacado de config/pescador.php (el comprobante de pago).
     *
     * @throws ValidationException si el archivo supera el límite del sistema.
     */
    public function file(UploadedFile $file, string $folder, string $disk = 'public', ?int $maxKb = null): string
    {
        $this->verificarPeso($file, $maxKb ?? (int) config('pescador.archivos.max_kb'));

        $ext = $file->getClientOriginalExtension();
        $newFileName = Str::random(20).time().'.'.$ext;

        // Se agrupa por mes ('September2026') para que ninguna carpeta junte
        // decenas de miles de archivos: listarla se vuelve lentísimo, y en s3
        // los prefijos muy poblados también se degradan.
        $directory = $folder.'/'.date('FY');
        $path = $directory.'/'.$newFileName;

        // Cuál es el disco activo lo decide App\Support\Archivos, que es el
        // mismo que después arma la URL y borra: si lo decidiera cada uno por su
        // cuenta, escribir y leer podrían terminar mirando discos distintos.
        $activeDisk = config('filesystems.default') === 's3' ? 's3' : $disk;

        Storage::disk($activeDisk)->makeDirectory($directory);

        /*
         * file_get_contents() carga el archivo entero en memoria antes de
         * escribirlo. Con un tope de pocos MB eso es inofensivo —y es justamente el
         * tope lo que lo vuelve inofensivo—: sin el límite de arriba, veinte
         * cargas simultáneas de 500 MB voltearían el servidor de PHP antes de
         * llegar a tocar el disco.
         */
        Storage::disk($activeDisk)->put($path, file_get_contents($file), 'public');

        return $path;
    }

    /**
     *  Guarda un PDF emitido por el sistema, PRIVADO: se sirve a través de El Pescador,
     *  que es donde se controla el permiso. Sin el tope de PESCADOR_ARCHIVO_MAX_MB: lo arma DomPDF, no un usuario.
     *
     * @return array{disco: string, ruta: string}
     */
    public function pdf(string $contenido, string $folder): array
    {
        // Mismo criterio que file(): s3 si es el disco del sistema; si no, el local privado.
        $disco = config('filesystems.default') === 's3' ? 's3' : 'local';
        $ruta = $folder.'/'.date('FY').'/'.Str::random(20).time().'.pdf';

        Storage::disk($disco)->put($ruta, $contenido, 'private');

        return ['disco' => $disco, 'ruta' => $ruta];
    }

    /**
     *  El límite de peso (PESCADOR_ARCHIVO_MAX_MB; el comprobante, PESCADOR_COMPROBANTE_PAGO_MAX_KB) — la última línea de defensa
     *
     * @throws ValidationException
     */
    private function verificarPeso(UploadedFile $file, int $maxKb): void
    {
        $maxBytes = $maxKb * 1024;

        if ($file->getSize() <= $maxBytes) {
            return;
        }

        $maxMb = round($maxKb / 1024, 1);
        $pesaMb = round($file->getSize() / 1024 / 1024, 1);

        throw ValidationException::withMessages([
            'archivo' => "El archivo pesa {$pesaMb} MB y el máximo permitido es {$maxMb} MB.",
        ]);
    }
}
