<?php

namespace App\Jobs;

use App\Models\JzMensaje;
use App\Services\ChatAdjunto;
use App\Services\ChatCifrado;
use App\Services\VideoHls;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Videos del chat en segundo plano:
 *  - Convierte a MP4 H.264 los que el navegador no reproduce (HEVC del iPhone, AVI, 3GP…).
 *  - Parte en pedacitos (HLS) los videos largos, para verlos sin cortes como en Netflix.
 */
class ConvertirVideoChat implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 4 * 3600;

    public function __construct(public int $mensajeId)
    {
        $this->onConnection('driver')->onQueue('driver');
    }

    public function handle(): void
    {
        $m = JzMensaje::find($this->mensajeId);
        if (!$m || !$m->archivo || $m->eliminado_en || (empty($m->meta['procesando']) && empty($m->meta['hls_pendiente']))) {
            return;
        }
        $tmp = ChatAdjunto::raiz().'/tmp/'.Str::uuid();
        File::ensureDirectoryExists($tmp, 0700);
        try {
            ChatCifrado::descifrarA(ChatAdjunto::ruta($m->archivo), $m->llave, $tmp.'/entrada');
            $fuente = $tmp.'/entrada';
            if (!empty($m->meta['procesando']) && !$this->convertir($m, $tmp)) {
                return;
            }
            if (is_file($tmp.'/salida.mp4')) {
                $fuente = $tmp.'/salida.mp4';
            }
            if (!empty($m->meta['hls_pendiente'])) {
                $this->partir($m, $fuente, $tmp);
            }
        } finally {
            File::deleteDirectory($tmp);
        }
    }

    /** Pasa a MP4 H.264 (para verlo y descargarlo en cualquier equipo). */
    private function convertir(JzMensaje $m, string $tmp): bool
    {
        try {
            ChatAdjunto::ffmpeg(['-i', $tmp.'/entrada', '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23',
                '-vf', "scale='min(1920,iw)':-2,format=yuv420p", '-c:a', 'aac', '-b:a', '128k', '-ac', '2', '-movflags', '+faststart', $tmp.'/salida.mp4'], $this->timeout - 60);
            $nuevo = 'chat/c/'.Str::uuid();
            $llave = ChatCifrado::cifrar($tmp.'/salida.mp4', ChatAdjunto::ruta($nuevo));
            $m->refresh();
            if ($m->eliminado_en || !$m->archivo) {
                File::delete(ChatAdjunto::ruta($nuevo));

                return false;
            }
            $viejo = $m->archivo;
            $meta = $m->meta;
            unset($meta['procesando']);
            $m->update(['archivo' => $nuevo, 'llave' => $llave, 'mime' => 'video/mp4', 'bytes' => filesize($tmp.'/salida.mp4'), 'meta' => $meta,
                'nombre' => preg_replace('/\.[^.]+$/', '', $m->nombre).'.mp4']);
            ChatAdjunto::borrar($viejo);

            return true;
        } catch (\Throwable $e) {
            $meta = $m->meta;
            unset($meta['procesando'], $meta['hls_pendiente']);
            $meta['error_video'] = true; // se puede descargar, pero no reproducir en el navegador
            $m->update(['meta' => $meta]);
            report($e);

            return false;
        }
    }

    /** Video largo: se parte en pedacitos de ~6 s para verlo sin cortes (HLS). */
    private function partir(JzMensaje $m, string $fuente, string $tmp): void
    {
        try {
            $p = ChatAdjunto::probar($fuente);
            $v = collect($p['streams'])->first(fn ($x) => ($x['codec_type'] ?? '') === 'video' && empty($x['disposition']['attached_pic']));
            $a = collect($p['streams'])->firstWhere('codec_type', 'audio');
            $hls = ChatAdjunto::partirVideo($fuente, $tmp, VideoHls::copiable($v, $a), $this->timeout - 60);
        } catch (\Throwable $e) {
            $meta = $m->refresh()->meta;
            unset($meta['hls_pendiente']); // se sigue viendo como antes (MP4)
            $m->update(['meta' => $meta]);
            report($e);

            return;
        }
        $m->refresh();
        if ($m->eliminado_en || !$m->archivo) {
            ChatAdjunto::borrar($hls['archivo']);

            return;
        }
        $meta = $m->meta;
        $viejo = $meta['hls']['archivo'] ?? null;
        unset($meta['hls_pendiente']);
        $meta['hls'] = $hls;
        $m->update(['meta' => $meta]);
        ChatAdjunto::borrar($viejo);
    }
}
