<?php

namespace App\Services\Driver;

use App\Models\Driver\Item;
use App\Services\MotorPdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Vistas previas del Driver.
 * - Imágenes: miniatura y versión liviana (también HEIC/TIFF), con el giro de la foto.
 * - PDF y Office (Office se pasa a PDF con LibreOffice): miniatura y páginas a pedido.
 * - Video: portada, miniaturas para la línea de tiempo y, si el navegador no lo puede
 *   reproducir (HEVC, AVI, WMV…), una copia MP4 H.264 lista para ver con saltos instantáneos.
 * - Audio: si el formato no se reproduce en el navegador, se convierte a M4A.
 */
class Vistas
{
    private const VIDEO_OK = ['h264', 'vp8', 'vp9', 'av1'];
    private const AUDIO_OK = ['aac', 'mp3', 'opus', 'vorbis', 'flac', 'pcm_s16le', 'pcm_s24le', 'pcm_u8', 'pcm_f32le'];

    public function __construct(private Almacen $almacen) {}

    public function python(): string
    {
        return (string) config('driver.python');
    }

    public function procesar(Item $i): void
    {
        $i->refresh();
        if ($i->esCarpeta() || !$i->version) {
            return;
        }
        $dir = $this->almacen->dirVistas($i);
        File::ensureDirectoryExists($dir, 0700);
        $i->update(['vista_estado' => 'procesando']);
        $origen = $this->almacen->absoluta($i->version->ruta);
        try {
            $meta = match ($i->clase) {
                'imagen' => $i->ext === 'svg' ? ['svg' => true] : $this->imagen($origen, $dir),
                'pdf' => $this->pdf($origen, $dir),
                'office' => $this->office($i, $origen, $dir),
                'video' => $this->video($i, $origen, $dir),
                'audio' => $this->audio($i, $origen, $dir),
                'texto' => [],
                default => null,
            };
            $i->refresh();
            if ($meta === null) {
                $i->update(['vista_estado' => 'no']);

                return;
            }
            $i->ponerMeta($meta);
            $i->vista_estado = 'lista';
            $i->save();
        } catch (\Throwable $e) {
            $i->refresh();
            $i->ponerMeta(['error' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo generar la vista previa.']);
            $i->vista_estado = 'error';
            $i->save();
            if (!$e instanceof RuntimeException) {
                report($e);
            }
        }
    }

    // ───────────── imágenes y PDF (motor Python) ─────────────

    private function motor(string $op, string $entrada, string $salida, array $opciones = []): array
    {
        if (!is_executable($this->python())) {
            throw new RuntimeException('Falta el motor de vistas previas (ejecute bin/instalar-driver.sh).');
        }
        $p = new Process([$this->python(), '-I', resource_path('driver/vistas.py'), $op, '--entrada', $entrada, '--salida', $salida, '--opciones', json_encode($opciones)], base_path(), ['PYTHONIOENCODING' => 'utf-8'], null, 300);
        $p->run();
        $lineas = array_filter(explode("\n", trim($p->getOutput())));
        $r = json_decode((string) end($lineas), true);
        if (!is_array($r) || empty($r['ok'])) {
            if ($p->getErrorOutput()) {
                report(new RuntimeException('Driver vistas ('.$op.'): '.Str::limit($p->getErrorOutput(), 600)));
            }
            throw new RuntimeException($r['error'] ?? 'No se pudo generar la vista previa.');
        }
        unset($r['ok']);

        return $r;
    }

    private function imagen(string $origen, string $dir): array
    {
        $r = $this->motor('imagen', $origen, $dir);

        return ['ancho' => $r['ancho'], 'alto' => $r['alto'], 'mini' => 'mini.webp', 'previa' => $r['previa'] ? 'previa.webp' : null, 'animada' => $r['animada']];
    }

    private function pdf(string $origen, string $dir): array
    {
        $r = $this->motor('pdf', $origen, $dir);

        return ['paginas' => $r['paginas'], 'tamanos' => $r['tamanos'] ?? null, 'protegido' => $r['protegido'] ?? false, 'mini' => empty($r['protegido']) ? 'mini.webp' : null];
    }

    private function office(Item $i, string $origen, string $dir): array
    {
        $tmp = $dir.'/_office';
        File::ensureDirectoryExists($tmp, 0700);
        try {
            $copia = $tmp.'/documento.'.$i->ext; // LibreOffice necesita la extensión real
            File::copy($origen, $copia);
            $r = app(MotorPdf::class)->ejecutar('word_a_pdf', [$copia], $tmp, ['nombre' => 'previa']);
            File::move($tmp.'/'.$r['archivos'][0], $dir.'/previa.pdf');
        } finally {
            File::deleteDirectory($tmp);
        }

        return ['pdf' => 'previa.pdf'] + $this->pdf($dir.'/previa.pdf', $dir);
    }

    /** Imagen de una página de un PDF (o de un documento de Office ya pasado a PDF). */
    public function pagina(Item $i, int $n, int $ancho): string
    {
        $dir = $this->almacen->dirVistas($i).'/paginas';
        $ancho = (int) (ceil(max(200, min(2400, $ancho)) / 200) * 200);
        $archivo = $dir.'/p'.$n.'-'.$ancho.'.webp';
        if (is_file($archivo)) {
            return $archivo;
        }
        $fuente = $i->clase === 'office' ? $this->almacen->dirVistas($i).'/previa.pdf' : $this->almacen->absoluta($i->version->ruta);
        if (!is_file($fuente)) {
            throw new RuntimeException('La vista previa todavía no está lista.');
        }
        File::ensureDirectoryExists($dir, 0700);
        $this->motor('pagina', $fuente, $dir, ['pagina' => $n, 'ancho' => $ancho]);

        return $archivo;
    }

    // ───────────── video y audio (ffmpeg) ─────────────

    public function ffmpeg(): string
    {
        return (string) config('driver.ffmpeg');
    }

    private function probar(string $origen): array
    {
        $p = new Process([(string) config('driver.ffprobe'), '-v', 'error', '-print_format', 'json', '-show_format', '-show_streams', $origen], null, null, null, 120);
        $p->run();
        $j = json_decode($p->getOutput(), true);
        if (!is_array($j) || empty($j['streams'])) {
            throw new RuntimeException('No se pudo leer el archivo de video o audio.');
        }

        return $j;
    }

    private function correr(array $args, int $tiempo = 600, ?callable $avance = null): void
    {
        $p = new Process(array_merge([$this->ffmpeg(), '-hide_banner', '-loglevel', 'error', '-y'], $args), null, null, null, $tiempo);
        $p->run($avance ? fn ($tipo, $buffer) => $tipo === Process::OUT && $avance($buffer) : null);
        if (!$p->isSuccessful()) {
            throw new RuntimeException('ffmpeg no pudo procesar el archivo: '.Str::limit(trim($p->getErrorOutput()), 200));
        }
    }

    private function video(Item $i, string $origen, string $dir): array
    {
        if (!is_executable($this->ffmpeg())) {
            throw new RuntimeException('Falta ffmpeg en el servidor.');
        }
        $j = $this->probar($origen);
        $v = collect($j['streams'])->first(fn ($s) => ($s['codec_type'] ?? '') === 'video' && empty($s['disposition']['attached_pic']));
        $a = collect($j['streams'])->firstWhere('codec_type', 'audio');
        if (!$v) {
            return $this->audio($i, $origen, $dir);
        }
        $dur = (float) ($j['format']['duration'] ?? $v['duration'] ?? 0);
        $ancho = (int) ($v['width'] ?? 0);
        $alto = (int) ($v['height'] ?? 0);
        $giro = (int) ($v['side_data_list'][0]['rotation'] ?? $v['tags']['rotate'] ?? 0);
        if (abs($giro) % 180 === 90) {
            [$ancho, $alto] = [$alto, $ancho];
        }
        $meta = ['duracion' => round($dur, 2), 'ancho' => $ancho, 'alto' => $alto, 'vcodec' => $v['codec_name'] ?? null, 'acodec' => $a['codec_name'] ?? null];

        // Portada: un cuadro al 10 % (evita el negro del inicio).
        $t = $dur > 0 ? min($dur * 0.1, 8) : 0;
        $this->correr(['-ss', (string) round($t, 2), '-i', $origen, '-frames:v', '1', '-vf', 'scale=640:-2', '-q:v', '4', $dir.'/mini.jpg'], 120);
        $meta['mini'] = 'mini.jpg';
        $i->ponerMeta($meta);
        $i->save();

        // Miniaturas de la línea de tiempo (una lámina de hasta 100 cuadros, solo cuadros clave: rápido).
        if ($dur >= 4) {
            $n = (int) max(10, min(100, round($dur / 3)));
            $cols = 10;
            $filas = (int) ceil($n / $cols);
            $intervalo = $dur / $n;
            $mh = (int) (2 * round(160 * ($alto ?: 9) / max($ancho, 1) / 2));
            try {
                $this->correr(['-skip_frame', 'nokey', '-i', $origen, '-an', '-vf', "fps=1/{$intervalo},scale=160:{$mh},tile={$cols}x{$filas}", '-frames:v', '1', '-fps_mode', 'vfr', '-q:v', '5', $dir.'/sprite.jpg'], 1800);
                $meta['sprite'] = ['archivo' => 'sprite.jpg', 'n' => $n, 'cols' => $cols, 'filas' => $filas, 'intervalo' => $intervalo, 'ancho' => 160, 'alto' => $mh];
            } catch (RuntimeException) {
                // la línea de tiempo funciona igual sin miniaturas
            }
        }

        // ¿Se puede ver tal cual en el navegador?
        $pix = $v['pix_fmt'] ?? '';
        $videoOk = in_array($v['codec_name'] ?? '', self::VIDEO_OK, true) && !(($v['codec_name'] ?? '') === 'h264' && !in_array($pix, ['yuv420p', 'yuvj420p'], true));
        $audioOk = !$a || in_array($a['codec_name'] ?? '', ['aac', 'mp3', 'opus', 'vorbis'], true);
        $contenedorOk = in_array($i->ext, ['mp4', 'm4v', 'mov', 'webm'], true);
        if ($videoOk && $audioOk && $contenedorOk) {
            $meta['reproducir'] = 'original';
            $meta['tipo'] = $i->ext === 'webm' ? 'video/webm' : 'video/mp4';

            return $this->pedacitos($i, $meta, $origen, $dir, \App\Services\VideoHls::copiable($v, $a));
        }

        // Conversión con avance visible en el reproductor.
        $i->ponerMeta($meta + ['progreso' => 0]);
        $i->save();
        $ultimo = 0;
        $avance = function (string $buffer) use ($i, $dur, &$ultimo) {
            if ($dur <= 0 || !preg_match_all('/out_time_us=(\d+)/', $buffer, $m)) {
                return;
            }
            $pct = min(99, (int) round(end($m[1]) / 1e6 / $dur * 100));
            if (time() - $ultimo >= 3) {
                $ultimo = time();
                $i->ponerMeta(['progreso' => $pct]);
                $i->saveQuietly();
            }
        };
        $salida = $dir.'/video.mp4';
        $remux = in_array($v['codec_name'] ?? '', ['h264'], true) && $videoOk && $audioOk;
        $args = $remux
            ? ['-i', $origen, '-map', '0:v:0', '-map', '0:a:0?', '-c', 'copy', '-movflags', '+faststart', '-progress', 'pipe:1', '-nostats', $salida]
            : ['-i', $origen, '-map', '0:v:0', '-map', '0:a:0?', '-c:v', 'libx264', '-preset', (string) config('driver.preset'), '-crf', '22',
                '-vf', "scale='min(1920,iw)':-2:flags=lanczos,format=yuv420p", '-c:a', 'aac', '-b:a', '160k', '-ac', '2',
                '-movflags', '+faststart', '-progress', 'pipe:1', '-nostats', $salida];
        $this->correr($args, (int) config('driver.tiempo_video'), $avance);
        $meta['reproducir'] = 'video.mp4';
        $meta['tipo'] = 'video/mp4';
        $meta['progreso'] = 100;
        $meta['convertido'] = $remux ? 'reempaquetado' : 'h264';

        // El MP4 convertido ya está derecho y en H.264: partirlo es solo copiar.
        return $this->pedacitos($i, $meta, $salida, $dir, $remux ? \App\Services\VideoHls::copiable($v, $a) : true);
    }

    /**
     * Video largo: además se parte en pedacitos de ~6 s (HLS) para verlo sin cortes, como en Netflix.
     * Si algo falla, el video se sigue viendo como antes (completo).
     */
    private function pedacitos(Item $i, array $meta, string $fuente, string $dir, bool $copiar): array
    {
        if (($meta['duracion'] ?? 0) < \App\Services\VideoHls::DESDE) {
            return $meta;
        }
        $i->ponerMeta($meta);
        $i->vista_estado = 'lista'; // mientras se parte, ya se puede ver completo
        $i->save();
        File::deleteDirectory($dir.'/hls');
        try {
            $segs = \App\Services\VideoHls::generar($fuente, $dir.'/hls', $copiar, (int) config('driver.tiempo_video'));
            $meta['hls'] = count($segs);
        } catch (\Throwable $e) {
            File::deleteDirectory($dir.'/hls');
            report($e);
        }

        return $meta;
    }

    private function audio(Item $i, string $origen, string $dir): array
    {
        if (!is_executable($this->ffmpeg())) {
            throw new RuntimeException('Falta ffmpeg en el servidor.');
        }
        $j = $this->probar($origen);
        $a = collect($j['streams'])->firstWhere('codec_type', 'audio');
        if (!$a) {
            throw new RuntimeException('El archivo no tiene audio.');
        }
        $meta = ['duracion' => round((float) ($j['format']['duration'] ?? 0), 2), 'acodec' => $a['codec_name'] ?? null,
            'titulo' => $j['format']['tags']['title'] ?? null, 'artista' => $j['format']['tags']['artist'] ?? null];
        // Carátula incluida en el archivo (MP3, M4A…).
        if (collect($j['streams'])->first(fn ($s) => !empty($s['disposition']['attached_pic']))) {
            try {
                $this->correr(['-i', $origen, '-an', '-frames:v', '1', '-vf', 'scale=640:-2', $dir.'/mini.jpg'], 60);
                $meta['mini'] = 'mini.jpg';
            } catch (RuntimeException) {
            }
        }
        if (in_array($a['codec_name'] ?? '', self::AUDIO_OK, true) && in_array($i->ext, ['mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus', 'flac', 'webm', 'mp4'], true)) {
            $meta['reproducir'] = 'original';
            $meta['tipo'] = $i->mime ?: 'audio/mpeg';

            return $meta;
        }
        $this->correr(['-i', $origen, '-vn', '-c:a', 'aac', '-b:a', '192k', '-movflags', '+faststart', $dir.'/audio.m4a'], 1800);
        $meta['reproducir'] = 'audio.m4a';
        $meta['tipo'] = 'audio/mp4';

        return $meta;
    }
}
