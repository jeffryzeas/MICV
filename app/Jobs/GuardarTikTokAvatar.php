<?php
namespace App\Jobs;

use App\Models\TikTokAdjunto;
use App\Services\{TikTokConsulta, TikTokVideo};
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Descarga (o reemplaza) la foto de perfil de un usuario. Hay una sola carpeta por usuario:
 * la foto nueva sobrescribe a la anterior y no se acumulan copias.
 */
class GuardarTikTokAvatar implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 45;
    public bool $failOnTimeout = true;

    public function __construct(public string $id)
    {
        $this->onConnection('tiktok-evidencias')->onQueue('tiktok-evidencias');
    }

    public function handle(TikTokVideo $video): void
    {
        // Se toma el trabajo una sola vez: foto nueva (pendiente) o reemplazo de una existente (actualizar).
        $tomada = TikTokAdjunto::whereKey($this->id)->where('estado', 'pendiente')->update(['estado' => 'procesando'])
            || TikTokAdjunto::whereKey($this->id)->where('actualizar', true)->update(['actualizar' => false]);
        if (!$tomada) {
            return;
        }
        $a = TikTokAdjunto::find($this->id);
        if (!$a) {
            return;
        }
        $disk = Storage::disk('local');
        $dir = 'tiktok/avatares/' . $a->id;
        $imagen = $a->imagen_clave;
        $tenia = $a->archivo !== null;
        $ahora = TikTokConsulta::ahora();
        try {
            [$bytes, $mime] = $video->descargarImagen($a->origen_url);
            $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime];
            $archivo = $dir . '/original.' . $ext;
            if (!$disk->put($archivo, $bytes, ['visibility' => 'private'])) {
                throw new \RuntimeException();
            }
            $miniatura = null;
            $vista = app(\App\Services\TikTokMiniatura::class)->crear($bytes, $mime);
            if ($vista) {
                $miniatura = $dir . '/vista.' . ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$vista[1]];
                if (!$disk->put($miniatura, $vista[0], ['visibility' => 'private'])) {
                    $miniatura = null;
                }
            }
            // Se borra cualquier archivo anterior con otra extensión: queda una sola foto.
            foreach ($disk->files($dir) as $f) {
                if ($f !== $archivo && $f !== $miniatura) {
                    $disk->delete($f);
                }
            }
            if (!TikTokAdjunto::whereKey($a->id)->exists()) {
                $disk->deleteDirectory($dir);

                return;
            }
            // Solo se confirma si mientras tanto no llegó otra foto distinta (esa tendrá su propia descarga).
            TikTokAdjunto::whereKey($a->id)->where('imagen_clave', $imagen)->update([
                'estado' => 'listo', 'archivo' => $archivo, 'miniatura' => $miniatura, 'sha256' => hash('sha256', $bytes), 'mime' => $mime,
                'bytes' => strlen($bytes), 'descargado_ms' => $ahora, 'revisado_ms' => $ahora, 'error' => null,
            ]);
        } catch (\Throwable) {
            if ($tenia) {
                // Falló el reemplazo: se conserva la foto anterior y se reintenta más adelante.
                TikTokAdjunto::whereKey($this->id)->update(['estado' => 'listo', 'revisado_ms' => $ahora, 'error' => 'No se pudo actualizar la foto; se conserva la anterior.']);

                return;
            }
            $disk->deleteDirectory($dir);
            TikTokAdjunto::whereKey($this->id)->update(['estado' => 'error', 'revisado_ms' => $ahora, 'error' => 'No se pudo conservar esta foto pública. El comentario se conserva.']);
        }
    }

    public function failed(?\Throwable $e): void
    {
        $a = TikTokAdjunto::find($this->id);
        if (!$a) {
            return;
        }
        if ($a->archivo) {
            $a->update(['estado' => 'listo', 'actualizar' => false, 'error' => 'La actualización de la foto se interrumpió; se conserva la anterior.']);

            return;
        }
        if (in_array($a->estado, ['pendiente', 'procesando'], true)) {
            $a->update(['estado' => 'error', 'error' => 'La descarga de la foto se interrumpió.']);
            Storage::disk('local')->deleteDirectory('tiktok/avatares/' . $this->id);
        }
    }
}
