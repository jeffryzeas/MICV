<?php

namespace App\Services\Nasa;

use RuntimeException;

/** Biblioteca de imágenes, videos y audios de la NASA (images-api.nasa.gov, sin llave). */
class Biblioteca
{
    public const SUGERENCIAS = ['James Webb', 'Artemis', 'Apolo 11', 'Marte Perseverance', 'Saturno', 'Júpiter', 'Estación Espacial', 'Hubble', 'Nebulosa', 'Galaxia', 'Eclipse', 'Aurora', 'Luna', 'Sol', 'Costa Rica', 'Nicaragua'];

    /** Traducciones simples para que las búsquedas en español encuentren resultados (la biblioteca está en inglés). */
    private const TRADUCCION = [
        'luna' => 'moon', 'sol' => 'sun', 'marte' => 'mars', 'tierra' => 'earth', 'saturno' => 'saturn', 'júpiter' => 'jupiter', 'jupiter' => 'jupiter',
        'venus' => 'venus', 'mercurio' => 'mercury', 'neptuno' => 'neptune', 'urano' => 'uranus', 'plutón' => 'pluto', 'pluton' => 'pluto',
        'galaxia' => 'galaxy', 'nebulosa' => 'nebula', 'estrella' => 'star', 'cometa' => 'comet', 'asteroide' => 'asteroid', 'agujero negro' => 'black hole',
        'estación espacial' => 'space station', 'estacion espacial' => 'space station', 'astronauta' => 'astronaut', 'cohete' => 'rocket', 'lanzamiento' => 'launch',
        'eclipse' => 'eclipse', 'aurora' => 'aurora', 'huracán' => 'hurricane', 'huracan' => 'hurricane', 'volcán' => 'volcano', 'volcan' => 'volcano',
        'apolo' => 'apollo', 'transbordador' => 'space shuttle', 'telescopio' => 'telescope', 'satélite' => 'satellite', 'satelite' => 'satellite',
    ];

    public static function traducir(string $q): string
    {
        $t = mb_strtolower(trim($q));
        foreach (self::TRADUCCION as $es => $en) {
            $t = preg_replace('/\b'.preg_quote($es, '/').'\b/u', $en, $t);
        }

        return $t;
    }

    public static function buscar(string $q, string $tipo = '', ?int $desde = null, ?int $hasta = null, int $pagina = 1): array
    {
        $q = trim(mb_substr($q, 0, 100));
        if ($q === '') {
            throw new RuntimeException('Escriba qué quiere buscar.');
        }
        $params = ['q' => self::traducir($q), 'page' => max(1, min(100, $pagina)), 'page_size' => 24];
        if (in_array($tipo, ['image', 'video', 'audio'], true)) {
            $params['media_type'] = $tipo;
        }
        if ($desde) {
            $params['year_start'] = max(1920, min((int) date('Y'), $desde));
        }
        if ($hasta) {
            $params['year_end'] = max(1920, min((int) date('Y'), $hasta));
        }
        $r = Cliente::json('imagenes', 'https://images-api.nasa.gov/search', $params, 86400);
        $c = $r['datos']['collection'] ?? [];
        $items = [];
        foreach ((array) ($c['items'] ?? []) as $it) {
            $d = $it['data'][0] ?? null;
            if (!$d || empty($d['nasa_id'])) {
                continue;
            }
            $mini = collect($it['links'] ?? [])->firstWhere('rel', 'preview')['href'] ?? null;
            $items[] = [
                'id' => (string) $d['nasa_id'],
                'titulo' => (string) ($d['title'] ?? ''),
                'descripcion' => mb_substr(trim(html_entity_decode(strip_tags((string) ($d['description'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 1500),
                'fecha' => substr((string) ($d['date_created'] ?? ''), 0, 10),
                'centro' => (string) ($d['center'] ?? ''),
                'tipo' => (string) ($d['media_type'] ?? 'image'),
                'palabras' => array_slice(array_values(array_filter((array) ($d['keywords'] ?? []), 'is_string')), 0, 8),
                'mini' => $mini ? self::https($mini) : null,
            ];
        }

        return [
            'consulta' => $params['q'],
            'items' => $items,
            'total' => (int) ($c['metadata']['total_hits'] ?? count($items)),
            'pagina' => $params['page'],
            'hay_mas' => collect($c['links'] ?? [])->contains('rel', 'next'),
            'desactualizado' => $r['desactualizado'],
        ];
    }

    private static function https(string $u): string
    {
        return str_replace(' ', '%20', preg_replace('~^http://~i', 'https://', $u));
    }

    /** Archivos de un elemento: original, grande, videos y subtítulos. */
    public static function archivos(string $id): array
    {
        if (!preg_match('/^[\w.\- ]{2,120}$/u', $id)) {
            throw new RuntimeException('Elemento no válido.');
        }
        $r = Cliente::json('imagenes', 'https://images-api.nasa.gov/asset/'.rawurlencode($id), [], 7 * 86400);
        $urls = collect($r['datos']['collection']['items'] ?? [])->pluck('href')->filter(fn ($u) => is_string($u) && preg_match('~^https?://[\w.-]*nasa\.gov/~i', $u))->map(fn ($u) => self::https($u))->values();
        $buscar = fn (string $patron) => $urls->first(fn ($u) => preg_match($patron, $u));

        return [
            'original' => $buscar('/~orig\.(jpe?g|png|tif|gif)$/i'),
            'grande' => $buscar('/~large\.(jpe?g|png)$/i') ?? $buscar('/~medium\.(jpe?g|png)$/i') ?? $buscar('/~orig\.(jpe?g|png)$/i'),
            'video' => $buscar('/~(mobile|medium|small)\.mp4$/i') ?? $buscar('/~orig\.mp4$/i') ?? $buscar('/\.mp4$/i'),
            'video_hd' => $buscar('/~orig\.mp4$/i') ?? $buscar('/~large\.mp4$/i'),
            'audio' => $buscar('/\.(mp3|m4a|wav)$/i'),
            'subtitulos' => $buscar('/\.(vtt)$/i'),
            'todos' => $urls->take(30)->all(),
        ];
    }
}
