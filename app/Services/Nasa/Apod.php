<?php

namespace App\Services\Nasa;

use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Foto astronómica del día (APOD) con la API NUEVA de science.nasa.gov (WordPress, sin llave).
 * La API vieja (api.nasa.gov/planetary/apod) se archivó el 1 de diciembre de 2026 y ya no se usa.
 * Fechas en la API: YYMMDD. Listas: máximo 25 por página, total en X-WP-Total / X-WP-TotalPages.
 */
class Apod
{
    public const BASE = 'https://science.nasa.gov/wp-json/wp/v2/apod-basic';

    public const PRIMERA = '1995-06-16';

    private static function yymmdd(Carbon $f): string
    {
        return $f->format('ymd');
    }

    public static function fechaValida(?string $f): ?Carbon
    {
        if (!$f || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            return null;
        }
        try {
            $d = Carbon::createFromFormat('Y-m-d', $f, 'America/New_York')->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        return $d->betweenIncluded(Carbon::parse(self::PRIMERA, 'America/New_York'), now('America/New_York')->endOfDay()) ? $d : null;
    }

    public static function hoy(): array
    {
        $r = Cliente::json('apod', self::BASE, ['per_page' => 1], 1800);
        $lista = self::lista($r['datos']);
        if (!$lista) {
            throw new RuntimeException('La NASA todavía no publica la foto de hoy.');
        }

        return ['foto' => $lista[0], 'desactualizado' => $r['desactualizado']];
    }

    public static function fecha(Carbon $f): array
    {
        $pasada = $f->lt(now('America/New_York')->startOfDay());
        $r = Cliente::json('apod', self::BASE.'/'.self::yymmdd($f), [], $pasada ? 30 * 86400 : 1800);
        $lista = self::lista($r['datos']);
        if (!$lista) {
            throw new RuntimeException('No hay foto publicada para el '.$f->format('d/m/Y').'.');
        }

        return ['foto' => $lista[0], 'desactualizado' => $r['desactualizado']];
    }

    /** Fotos más recientes, por páginas (o un rango de fechas, o una búsqueda). */
    public static function pagina(int $pagina = 1, int $porPagina = 12, ?Carbon $desde = null, ?Carbon $hasta = null, string $buscar = ''): array
    {
        $q = ['per_page' => max(1, min(25, $porPagina)), 'page' => max(1, $pagina)];
        if ($desde && $hasta) {
            $q += ['date_from' => self::yymmdd($desde), 'date_to' => self::yymmdd($hasta)];
        }
        if ($buscar !== '') {
            $q['search'] = mb_substr($buscar, 0, 80);
        }
        $historico = $hasta && $hasta->lt(now()->subDays(2));
        $r = Cliente::json('apod', self::BASE, $q, $historico ? 7 * 86400 : 1800);
        $fotos = self::lista($r['datos']);
        if ($buscar !== '') {
            // Por si el servidor no filtra: se dejan solo las que mencionan lo buscado.
            $b = mb_strtolower($buscar);
            $fotos = array_values(array_filter($fotos, fn ($x) => str_contains(mb_strtolower($x['titulo'].' '.$x['explicacion']), $b)));
        }

        return [
            'fotos' => $fotos,
            'total' => (int) ($r['cabeceras']['total'] ?? count($fotos)),
            'paginas' => (int) ($r['cabeceras']['paginas'] ?? 1),
            'pagina' => $q['page'],
            'desactualizado' => $r['desactualizado'],
        ];
    }

    public static function azar(): array
    {
        $ini = Carbon::parse(self::PRIMERA)->timestamp;
        $fin = now()->subDay()->timestamp;
        $ultimo = null;
        for ($i = 0; $i < 4; $i++) {
            $f = Carbon::createFromTimestamp(random_int($ini, $fin), 'America/New_York')->startOfDay();
            try {
                return self::fecha($f);
            } catch (RuntimeException $e) {
                $ultimo = $e; // algunos días de 1995 no tienen foto: se prueba otro
            }
        }
        throw $ultimo ?? new RuntimeException('No se pudo elegir una foto al azar.');
    }

    /** @return array<int,array> */
    public static function lista(mixed $datos): array
    {
        if (!is_array($datos)) {
            return [];
        }
        $items = array_is_list($datos) ? $datos : [$datos];

        return array_values(array_filter(array_map(fn ($x) => is_array($x) ? self::normalizar($x) : null, $items)));
    }

    private static function texto(mixed $v): string
    {
        if (is_array($v)) {
            $v = $v['rendered'] ?? $v['raw'] ?? '';
        }
        $t = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], ["\n", "\n", "\n", "\n\n"], (string) $v)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/[ \t]+/", ' ', preg_replace("/\n{3,}/", "\n\n", $t)));
    }

    private static function urlLimpia(?string $u): ?string
    {
        if (!$u || !preg_match('~^https?://~i', $u)) {
            return null;
        }
        $u = preg_replace('~^http://~i', 'https://', $u);

        return strtok($u, '?') ?: $u;
    }

    public static function normalizar(array $x): ?array
    {
        $titulo = self::texto($x['title'] ?? '');
        // La API vieja devolvía un relleno «NASA Science» con el logo: no es una foto.
        if ($titulo === '' || mb_strtolower($titulo) === 'nasa science') {
            return null;
        }
        $exp = self::texto($x['explanation'] ?? $x['content'] ?? '');
        $exp = preg_replace('/^\s*Explanation:\s*/i', '', $exp);
        $exp = trim(preg_split("/Tomorrow'?s picture:/i", $exp)[0]);
        $fecha = null;
        try {
            $fecha = Carbon::parse(substr((string) ($x['date'] ?? ''), 0, 10))->format('Y-m-d');
        } catch (\Throwable) {
        }
        $hd = self::urlLimpia($x['hdurl'] ?? null);
        $url = $x['url'] ?? null;
        $tipo = ($x['media_type'] ?? null) ?: ($hd ? 'image' : 'video');
        if (!$hd && $url && preg_match('~\.(jpe?g|png|gif|webp)(\?|$)~i', (string) $url)) {
            $hd = self::urlLimpia($url);
        }
        // Video: se busca un reproductor de YouTube o Vimeo (en url o en el HTML).
        $video = null;
        foreach ([(string) $url, (string) ($x['basic_html'] ?? ''), (string) (is_array($x['content'] ?? null) ? ($x['content']['rendered'] ?? '') : '')] as $fuente) {
            if (preg_match('~https?://(?:www\.)?(?:youtube(?:-nocookie)?\.com/(?:embed/|watch\?v=)|youtu\.be/)([\w-]{6,})~i', $fuente, $m)) {
                $video = ['tipo' => 'youtube', 'id' => $m[1], 'embed' => 'https://www.youtube-nocookie.com/embed/'.$m[1].'?rel=0'];
                break;
            }
            if (preg_match('~https?://(?:player\.)?vimeo\.com/(?:video/)?(\d+)~i', $fuente, $m)) {
                $video = ['tipo' => 'vimeo', 'id' => $m[1], 'embed' => 'https://player.vimeo.com/video/'.$m[1]];
                break;
            }
            if (preg_match('~https://[^\s"\']+\.mp4~i', $fuente, $m)) {
                $video = ['tipo' => 'mp4', 'id' => null, 'embed' => $m[0]];
                break;
            }
        }
        $enlace = $x['permalink'] ?? $x['link'] ?? (($url && !preg_match('~\.(jpe?g|png|gif|webp)~i', (string) $url)) ? $url : null);
        $credito = self::texto($x['copyright'] ?? $x['credit'] ?? '');
        $credito = preg_replace('/^(Image Credit( & Copyright)?|Credit( & Copyright)?|Copyright)\s*:\s*/i', '', $credito);
        $chica = $hd && str_contains($hd, 'assets.science.nasa.gov') ? $hd.'?w=900' : $hd;

        return [
            'id' => $fecha ? Carbon::parse($fecha)->format('ymd') : md5($titulo),
            'fecha' => $fecha,
            'titulo' => $titulo,
            'explicacion' => $exp,
            'tipo' => $video ? 'video' : ($tipo === 'video' ? 'video' : 'imagen'),
            'imagen' => $chica,
            'hd' => $hd,
            'video' => $video,
            'credito' => $credito ?: null,
            'enlace' => $enlace && preg_match('~^https://~', (string) $enlace) ? $enlace : ($fecha ? 'https://science.nasa.gov/apod/' : null),
        ];
    }
}
