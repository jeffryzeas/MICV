<?php

namespace App\Jobs;

use App\Models\JzMensaje;
use App\Services\ChatAdjunto;
use App\Services\ChatCifrado;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Convierte a MP4 H.264 un video del chat que el navegador no reproduce (HEVC del iPhone, AVI, 3GP…). */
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
        if (!$m || !$m->archivo || $m->eliminado_en || empty($m->meta['procesando'])) {
            return;
        }
        $tmp = ChatAdjunto::raiz().'/tmp/'.Str::uuid();
        File::ensureDirectoryExists($tmp, 0700);
        try {
            ChatCifrado::descifrarA(\App\Services\ChatAdjunto::ruta($m->archivo), $m->llave, $tmp.'/entrada');
            ChatAdjunto::ffmpeg(['-i', $tmp.'/entrada', '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23',
                '-vf', "scale='min(1920,iw)':-2,format=yuv420p", '-c:a', 'aac', '-b:a', '128k', '-ac', '2', '-movflags', '+faststart', $tmp.'/salida.mp4'], $this->timeout - 60);
            $nuevo = 'chat/c/'.Str::uuid();
            $llave = ChatCifrado::cifrar($tmp.'/salida.mp4', \App\Services\ChatAdjunto::ruta($nuevo));
            $m->refresh();
            if ($m->eliminado_en || !$m->archivo) {
                File::delete(\App\Services\ChatAdjunto::ruta($nuevo));

                return;
            }
            $viejo = $m->archivo;
            $meta = $m->meta;
            unset($meta['procesando']);
            $m->update(['archivo' => $nuevo, 'llave' => $llave, 'mime' => 'video/mp4', 'bytes' => filesize($tmp.'/salida.mp4'), 'meta' => $meta,
                'nombre' => preg_replace('/\.[^.]+$/', '', $m->nombre).'.mp4']);
            ChatAdjunto::borrar($viejo);
        } catch (\Throwable $e) {
            $meta = $m->meta;
            unset($meta['procesando']);
            $meta['error_video'] = true; // se puede descargar, pero no reproducir en el navegador
            $m->update(['meta' => $meta]);
            report($e);
        } finally {
            File::deleteDirectory($tmp);
        }
    }
}
