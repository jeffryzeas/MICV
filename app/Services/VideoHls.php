<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Videos por pedacitos (HLS, como Netflix y YouTube): el video se parte en segmentos .ts de ~6 segundos
 * y el navegador los va pidiendo a medida que avanza. Cada pedido es corto, así que los videos largos
 * no se cortan por los límites de tiempo del servidor y se pueden adelantar al instante.
 */
class VideoHls
{
    /** Segundos de cada pedacito. */
    public const SEGUNDOS = 6;

    /** Desde esta duración (segundos) se prepara la versión por pedacitos. */
    public const DESDE = 60;

    /**
     * ¿Se puede copiar el video tal cual (sin volver a codificar)? H.264 4:2:0 sin girar y audio AAC/MP3 (o sin audio).
     * Los videos girados se recodifican: el contenedor .ts no guarda el giro del celular.
     */
    public static function copiable(?array $video, ?array $audio): bool
    {
        if (!$video || ($video['codec_name'] ?? '') !== 'h264' || !in_array($video['pix_fmt'] ?? '', ['yuv420p', 'yuvj420p'], true)) {
            return false;
        }
        $giro = (int) ($video['side_data_list'][0]['rotation'] ?? $video['tags']['rotate'] ?? 0);

        return $giro % 360 === 0 && (!$audio || in_array($audio['codec_name'] ?? '', ['aac', 'mp3'], true));
    }

    /**
     * Genera index.m3u8 y s00000.ts, s00001.ts… en $dir.
     *
     * @return array<int, array{0: float, 1: string}> [duración, archivo] de cada pedacito
     */
    public static function generar(string $entrada, string $dir, bool $copiar, int $tiempo, ?callable $avance = null): array
    {
        File::ensureDirectoryExists($dir, 0700);
        $codec = $copiar
            ? ['-c', 'copy']
            : ['-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-vf', "scale='min(1920,iw)':-2,format=yuv420p",
                '-force_key_frames', 'expr:gte(t,n_forced*'.self::SEGUNDOS.')', '-c:a', 'aac', '-b:a', '128k', '-ac', '2'];
        $args = array_merge(
            [(string) config('driver.ffmpeg'), '-hide_banner', '-loglevel', 'error', '-y', '-nostdin', '-progress', 'pipe:1', '-i', $entrada,
                '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1', '-sn', '-dn'],
            $codec,
            ['-f', 'hls', '-hls_time', (string) self::SEGUNDOS, '-hls_playlist_type', 'vod', '-hls_list_size', '0',
                '-hls_segment_type', 'mpegts', '-hls_flags', 'independent_segments',
                '-hls_segment_filename', $dir.'/s%05d.ts', $dir.'/index.m3u8'],
        );
        $p = new Process($args, null, null, null, $tiempo);
        $p->run(function ($tipo, $buffer) use ($avance) {
            if ($avance && $tipo === Process::OUT && preg_match_all('/out_time_us=(\d+)/', $buffer, $m)) {
                $avance((int) end($m[1]) / 1e6);
            }
        });
        if (!$p->isSuccessful()) {
            throw new RuntimeException('No se pudo partir el video: '.mb_substr(trim($p->getErrorOutput()), 0, 200));
        }

        return self::leer($dir.'/index.m3u8');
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
