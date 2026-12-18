<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Videos por pedacitos (HLS, como Netflix y YouTube): el video se parte en segmentos .ts de ~6 segundos, en varias
 * calidades, y el navegador los va pidiendo a medida que avanza (baja de calidad sola si el internet está lento). Cada pedido es corto, así que los videos largos
 * no se cortan por los límites de tiempo del servidor y se pueden adelantar al instante.
 */
class VideoHls
{
    /** Segundos de cada pedacito. */
    public const SEGUNDOS = 6;

    /** Desde esta duración (segundos) se prepara la versión por pedacitos. */
    public const DESDE = 20;

    /** Calidades (lado corto del video): bitrate de video y de audio. Como Netflix: el reproductor elige según el internet. */
    public const CALIDADES = [
        240 => [300, 48],
        360 => [700, 64],
        480 => [1200, 96],
        720 => [2500, 128],
    ];

    /** Calidades que tiene sentido sacar de un video cuyo lado corto mide $corto. */
    public static function escalera(int $corto): array
    {
        $l = array_values(array_filter(array_keys(self::CALIDADES), fn ($p) => $p <= max($corto, 1)));

        return $l ?: [max(2, $corto - $corto % 2)];
    }

    /**
     * ¿Se puede copiar el video tal cual (sin volver a codificar)? H.264 4:2:0 sin girar y audio AAC/MP3 (o sin audio).
     * (Se mantiene para decidir conversiones; los pedacitos siempre se codifican en varias calidades.)
     */
    public static function copiable(?array $video, ?array $audio): bool
    {
        if (!$video || ($video['codec_name'] ?? '') !== 'h264' || !in_array($video['pix_fmt'] ?? '', ['yuv420p', 'yuvj420p'], true)) {
            return false;
        }

        return self::giro($video) % 360 === 0 && (!$audio || in_array($audio['codec_name'] ?? '', ['aac', 'mp3'], true));
    }

    private static function giro(?array $video): int
    {
        return (int) ($video['side_data_list'][0]['rotation'] ?? $video['tags']['rotate'] ?? 0);
    }

    /**
     * Parte el video en pedacitos de ~6 s en VARIAS CALIDADES (240p, 360p, 480p, 720p según el original):
     * con internet lento el reproductor baja de calidad sola en vez de quedarse pegado, como Netflix.
     * Deja en $dir: master.m3u8 y v0/, v1/… con index.m3u8 y s00000.ts…
     *
     * @param  array  $sondeo  salida de ffprobe (streams)
     * @return array<int, array{ancho: int, alto: int, banda: int, codecs: string, seg: array<int, array{0: float, 1: string}>}>
     */
    public static function generar(string $entrada, string $dir, array $sondeo, int $tiempo, ?callable $avance = null, ?bool $rescate = false, bool $reparado = false): array
    {
        $v = collect($sondeo['streams'] ?? [])->first(fn ($x) => ($x['codec_type'] ?? '') === 'video' && empty($x['disposition']['attached_pic']));
        if (!$v) {
            throw new RuntimeException('El archivo no tiene video.');
        }
        $a = collect($sondeo['streams'] ?? [])->first(fn ($x) => ($x['codec_type'] ?? '') === 'audio');
        $audio = (bool) $a;
        $aacLc = $a && ($a['codec_name'] ?? '') === 'aac' && in_array($a['profile'] ?? 'LC', ['LC', 'HE-AAC', 'HE-AACv2'], true);
        [$w, $h] = [(int) ($v['width'] ?? 0), (int) ($v['height'] ?? 0)];
        if (abs(self::giro($v)) % 180 === 90) {
            [$w, $h] = [$h, $w];
        }
        $calidades = self::escalera(min($w, $h) ?: 360);
        $fps = 0.0;
        if (preg_match('#^(\d+)/(\d+)$#', (string) ($v['avg_frame_rate'] ?? $v['r_frame_rate'] ?? ''), $m) && (int) $m[2] > 0) {
            $fps = (int) $m[1] / (int) $m[2];
        }
        $n = count($calidades);
        $filtro = '[0:v]split='.$n.implode('', array_map(fn ($k) => "[s$k]", range(0, $n - 1)));
        $args = [(string) config('driver.ffmpeg'), '-hide_banner', '-loglevel', 'error', '-y', '-nostdin', '-progress', 'pipe:1', self::ENTRADA, $entrada];
        $mapas = [];
        $codec = ['-c:v', 'libx264', '-preset', 'veryfast', '-profile:v', 'main', '-level:v', '4.0', '-sc_threshold', '0',
            '-force_key_frames', 'expr:gte(t,n_forced*'.self::SEGUNDOS.')'];
        $flujos = [];
        foreach ($calidades as $k => $p) {
            [$vb, $ab] = self::CALIDADES[$p] ?? [300, 48];
            $filtro .= ";[s$k]scale='if(gt(iw,ih),-2,$p)':'if(gt(iw,ih),$p,-2)'".($fps > 30.5 ? ',fps=30' : '').",format=yuv420p[o$k]";
            $mapas = array_merge($mapas, ['-map', "[o$k]"], $audio ? ['-map', '0:a:0'] : []);
            $codec = array_merge($codec, ["-b:v:$k", $vb.'k', "-maxrate:v:$k", (int) ($vb * 1.07).'k', "-bufsize:v:$k", (int) ($vb * 1.5).'k'],
                $audio ? ["-b:a:$k", $ab.'k'] : []);
            $flujos[] = "v:$k".($audio ? ",a:$k" : '');
        }
        if ($audio) {
            $codec = array_merge($codec, ['-c:a', 'aac', '-ac', '2', '-ar', '44100']);
        }
        $args = array_merge($args, ['-filter_complex', $filtro], $mapas, $codec, ['-map_metadata', '-1', '-sn', '-dn',
            '-f', 'hls', '-hls_time', (string) self::SEGUNDOS, '-hls_playlist_type', 'vod', '-hls_list_size', '0',
            '-hls_segment_type', 'mpegts', '-hls_flags', 'independent_segments', '-master_pl_name', 'master.m3u8',
            '-hls_segment_filename', $dir.'/v%v/s%05d.ts', '-var_stream_map', implode(' ', $flujos), $dir.'/v%v/index.m3u8']);

        // 1.º intento normal. Si el archivo viene dañado (p. ej. «Invalid NAL unit size», descargas cortadas o mal armadas),
        // 2.º intento tolerante: se saltan los cuadros rotos y se rescata todo lo que se pueda ver, en vez de rendirse.
        $error = '';
        // 3.º el audio no se puede decodificar (p. ej. «Dependent coupling is not supported»): se copia tal cual sin decodificarlo.
        // 4.º (último recurso) sin el audio dañado: al menos se ve el video.
        $tol = ['-err_detect', 'ignore_err', '-fflags', '+discardcorrupt+genpts', '-max_error_rate', '1'];
        // Primera pasada ($rescate === false): solo el intento normal. Si el archivo viene dañado se repara ANTES de probar
        // los modos tolerantes (si no, saldría un video lleno de cuadros grises). Segunda pasada ($rescate === null): todo.
        $intentos = $rescate === false ? [[[], null]] : array_values(array_filter([
            $reparado ? [[], null] : null,
            [$tol, null],
            $audio && $aacLc ? [$tol, 'copiar'] : null,
            $audio ? [$tol, 'quitar'] : null,
        ]));
        foreach ($intentos as [$tolerante, $modoAudio]) {
            File::deleteDirectory($dir);
            File::ensureDirectoryExists($dir, 0700);
            $pos = array_search(self::ENTRADA, $args, true);
            $cmd = array_merge(array_slice($args, 0, $pos), $tolerante, ['-i'], array_slice($args, $pos + 1));
            if ($modoAudio === 'copiar') {
                $cmd = self::audioCopiado($cmd);
            } elseif ($modoAudio === 'quitar') {
                $cmd = self::sinAudio($cmd, $flujos);
            }
            $proc = new Process($cmd, null, null, null, $tiempo);
            $proc->run(function ($tipo, $buffer) use ($avance) {
                if ($avance && $tipo === Process::OUT && preg_match_all('/out_time_us=(\d+)/', $buffer, $m)) {
                    $avance((int) end($m[1]) / 1e6);
                }
            });
            if ($proc->isSuccessful() && is_file($dir.'/master.m3u8')) {
                if ($vars = self::leerMaestra($dir)) {
                    if ($modoAudio) {
                        \Illuminate\Support\Facades\Log::info('Video con audio dañado: '.($modoAudio === 'copiar' ? 'audio copiado sin decodificar' : 'se partió sin audio'));
                    }

                    return $vars;
                }
            }
            $error = self::resumenError($proc->getErrorOutput(), $proc->getExitCode());
            if ($proc->getExitCode() === null || str_contains($error, 'timed out')) {
                break; // se acabó el tiempo: no tiene caso repetir
            }
        }
        File::deleteDirectory($dir);

        // 3.er intento: el archivo trae los cuadros en otro formato del que dice (lo típico de videos bajados de páginas
        // de novelas). Python averigua el formato real, arma un MP4 sano y se parte ese.
        if ($rescate === false) {
            $sano = str_contains($error, 'dañado') ? self::rescatar($entrada, $dir.'-sano.mp4', $tiempo) : null;
            try {
                return self::generar($sano ?: $entrada, $dir, $sano ? self::sondeoDe($sano, $sondeo) : $sondeo, $tiempo, $avance, null, (bool) $sano);
            } finally {
                if ($sano) {
                    @unlink($sano);
                }
            }
        }

        throw new RuntimeException('No se pudo partir el video: '.$error);
    }

    /**
     * Repara un video H.264 dañado con resources/video/rescatar.py. Devuelve la ruta del MP4 sano o null.
     */
    public static function rescatar(string $entrada, string $salida, int $tiempo = 1800): ?string
    {
        $python = (new \Symfony\Component\Process\ExecutableFinder)->find('python3') ?: (string) config('driver.python');
        if (!$python || !is_executable($python)) {
            return null;
        }
        @unlink($salida);
        $p = new Process([$python, '-I', resource_path('video/rescatar.py'), $entrada, $salida, (string) config('driver.ffmpeg')], base_path(),
            ['PYTHONIOENCODING' => 'utf-8', 'PYTHONDONTWRITEBYTECODE' => '1'], null, $tiempo);
        try {
            $p->run();
        } catch (\Throwable) {
            @unlink($salida);

            return null;
        }
        $r = json_decode(trim((string) strrchr("\n".trim($p->getOutput()), "\n")), true);
        if (!($r['ok'] ?? false) || !is_file($salida) || filesize($salida) === 0) {
            @unlink($salida);
            \Illuminate\Support\Facades\Log::info('Video dañado sin reparar: '.($r['error'] ?? trim($p->getErrorOutput())));

            return null;
        }
        \Illuminate\Support\Facades\Log::info('Video dañado reparado: '.$r['metodo']);

        return $salida;
    }

    /** ffprobe del archivo reparado (si falla, el del original). */
    private static function sondeoDe(string $archivo, array $antes): array
    {
        try {
            return \App\Services\ChatAdjunto::probar($archivo);
        } catch (\Throwable) {
            return $antes;
        }
    }

    /** Copia el audio AAC tal cual (sin decodificar): evita los errores de audios raros o dañados. */
    private static function audioCopiado(array $cmd): array
    {
        $out = [];
        for ($k = 0; $k < count($cmd); $k++) {
            if (in_array($cmd[$k], ['-ac', '-ar'], true) || preg_match('/^-b:a:\d+$/', $cmd[$k])) {
                $k++;

                continue;
            }
            $out[] = $cmd[$k] === '-c:a' ? '-c:a' : $cmd[$k];
            if ($cmd[$k] === '-c:a') {
                $out[] = 'copy';
                $k++;
            }
        }

        return $out;
    }

    /** Sin audio: se quitan los -map 0:a:0, las opciones de audio y «,a:k» del var_stream_map. */
    private static function sinAudio(array $cmd, array $flujos): array
    {
        $out = [];
        for ($k = 0; $k < count($cmd); $k++) {
            if (($cmd[$k] === '-map' && ($cmd[$k + 1] ?? '') === '0:a:0') || in_array($cmd[$k], ['-c:a', '-ac', '-ar'], true) || preg_match('/^-b:a:\d+$/', $cmd[$k])) {
                $k++;

                continue;
            }
            $out[] = $cmd[$k] === implode(' ', $flujos) ? preg_replace('/,a:\d+/', '', $cmd[$k]) : $cmd[$k];
        }
        $pos = array_search('-filter_complex', $out, true);
        array_splice($out, $pos, 0, ['-an']);

        return $out;
    }

    /** Marca dónde va el archivo de entrada (las opciones tolerantes van antes de -i). */
    private const ENTRADA = '__entrada__';

    /** Error legible: sin las miles de líneas repetidas de cuadros rotos y con el final, que es donde ffmpeg dice por qué paró. */
    private static function resumenError(string $salida, ?int $codigo): string
    {
        $lineas = array_values(array_unique(array_map(fn ($l) => preg_replace('/0x[0-9a-f]+|\d+/i', '#', trim($l)), preg_split('/\R/', trim($salida)))));
        $cuadrosRotos = preg_match('/Invalid NAL|missing picture|error while decoding|corrupt|non-existing PPS|decode_slice/i', $salida) === 1;

        return ($cuadrosRotos ? 'el archivo de video viene dañado (cuadros rotos). ' : '').'código '.($codigo ?? '—').': '
            .mb_substr(implode(' | ', array_slice($lineas, -6)), 0, 600);
    }

    /** Lee master.m3u8 y las listas de cada calidad. */
    public static function leerMaestra(string $dir): array
    {
        $vars = [];
        $info = null;
        foreach (preg_split('/\R/', (string) @file_get_contents($dir.'/master.m3u8')) as $linea) {
            $linea = trim($linea);
            if (str_starts_with($linea, '#EXT-X-STREAM-INF:')) {
                $info = $linea;
            } elseif ($info && preg_match('#^v(\d+)/index\.m3u8$#', $linea, $m)) {
                preg_match('/BANDWIDTH=(\d+)/', $info, $b);
                preg_match('/RESOLUTION=(\d+)x(\d+)/', $info, $r);
                preg_match('/CODECS="([^"]+)"/', $info, $c);
                $vars[(int) $m[1]] = ['ancho' => (int) ($r[1] ?? 0), 'alto' => (int) ($r[2] ?? 0), 'banda' => (int) ($b[1] ?? 0),
                    'codecs' => $c[1] ?? 'avc1.4d4028,mp4a.40.2', 'seg' => self::leer($dir.'/v'.$m[1].'/index.m3u8')];
                $info = null;
            }
        }
        if (!$vars) {
            throw new RuntimeException('El video no produjo pedacitos.');
        }
        ksort($vars);

        return array_values($vars);
    }

    /**
     * Lista principal: una línea por calidad (de la más liviana a la mejor, así arranca rápido con internet lento).
     *
     * @param  array  $vars  [['ancho','alto','banda','codecs'], …]
     */
    public static function maestra(array $vars, callable $url): string
    {
        $l = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-INDEPENDENT-SEGMENTS'];
        foreach (array_values($vars) as $k => $v) {
            $l[] = '#EXT-X-STREAM-INF:BANDWIDTH='.max(1, (int) $v['banda']).($v['ancho'] ? ',RESOLUTION='.$v['ancho'].'x'.$v['alto'] : '').',CODECS="'.str_replace('"', '', $v['codecs']).'"';
            $l[] = $url($k);
        }

        return implode("\n", $l)."\n";
    }

    /** Lee una lista .m3u8 de ffmpeg. */
    public static function leer(string $m3u8): array
    {
        $segs = [];
        $dur = null;
        foreach (preg_split('/\R/', (string) @file_get_contents($m3u8)) as $linea) {
            $linea = trim($linea);
            if (preg_match('/^#EXTINF:([\d.]+)/', $linea, $m)) {
                $dur = (float) $m[1];
            } elseif ($linea !== '' && $linea[0] !== '#' && $dur !== null) {
                if (!preg_match('/^s\d{5}\.ts$/', $linea)) {
                    throw new RuntimeException('Lista de video inesperada.');
                }
                $segs[] = [round($dur, 3), $linea];
                $dur = null;
            }
        }
        if (!$segs) {
            throw new RuntimeException('El video no produjo pedacitos.');
        }

        return $segs;
    }

    /**
     * Lista HLS para el navegador. $url(n) devuelve la dirección del pedacito n.
     *
     * @param  array<int, float>  $duraciones
     */
    public static function lista(array $duraciones, callable $url): string
    {
        $l = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-PLAYLIST-TYPE:VOD', '#EXT-X-INDEPENDENT-SEGMENTS',
            '#EXT-X-TARGETDURATION:'.(int) ceil(max($duraciones ?: [self::SEGUNDOS])), '#EXT-X-MEDIA-SEQUENCE:0'];
        foreach (array_values($duraciones) as $n => $d) {
            $l[] = '#EXTINF:'.number_format((float) $d, 3, '.', '').',';
            $l[] = $url($n);
        }
        $l[] = '#EXT-X-ENDLIST';

        return implode("\n", $l)."\n";
    }

    /** Cabeceras comunes de la lista y de los pedacitos. */
    public static function cabeceras(bool $lista): array
    {
        return [
            'Content-Type' => $lista ? 'application/vnd.apple.mpegurl' : 'video/mp2t',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $lista ? 'private, no-cache' : 'private, max-age=86400',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ];
    }
}
