<?php

namespace App\Services\Nasa;

use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * La Tierra: mapas satelitales de Earthdata GIBS (reemplazo de la API Earth archivada),
 * la Tierra completa desde 1,5 millones de km (EPIC/DSCOVR) y eventos naturales (EONET).
 */
class Tierra
{
    /** Capas de GIBS (WMTS, EPSG:3857). clave => [nombre, capa, nivel máximo, formato, fecha fija|null, descripción] */
    public const CAPAS = [
        'terra' => ['Color real · Terra/MODIS', 'MODIS_Terra_CorrectedReflectance_TrueColor', 9, 'jpg', null, 'Foto del día como la vería un astronauta. Ideal para nubes, humo y tormentas.'],
        'aqua' => ['Color real · Aqua/MODIS (tarde)', 'MODIS_Aqua_CorrectedReflectance_TrueColor', 9, 'jpg', null, 'El mismo planeta unas horas después: compare el movimiento de las nubes.'],
        'viirs' => ['Color real · VIIRS (alta definición)', 'VIIRS_SNPP_CorrectedReflectance_TrueColor', 9, 'jpg', null, 'Satélite Suomi NPP: nitidez extra y menos huecos entre pasadas.'],
        'fuego' => ['Falso color 7-2-1 (incendios y quemas)', 'MODIS_Terra_CorrectedReflectance_Bands721', 9, 'jpg', null, 'La vegetación sale verde, las zonas quemadas rojizas y el agua oscura.'],
        'noche' => ['La Tierra de noche (Black Marble)', 'VIIRS_Black_Marble', 8, 'png', '2016-01-01', 'Luces de ciudades vistas desde el espacio.'],
        'temperatura' => ['Temperatura de la superficie (día)', 'MODIS_Terra_L3_Land_Surface_Temp_Daily_Day', 7, 'png', null, 'Qué tan caliente está el suelo: de azul (frío) a rojo (caliente).'],
    ];

    public static function capas(): array
    {
        return collect(self::CAPAS)->map(fn ($c, $k) => [
            'clave' => $k, 'nombre' => $c[0], 'nivel' => $c[2], 'fija' => $c[4], 'descripcion' => $c[5],
            'url' => 'https://gibs.earthdata.nasa.gov/wmts/epsg3857/best/'.$c[1].'/default/{fecha}/GoogleMapsCompatible_Level'.$c[2].'/{z}/{y}/{x}.'.$c[3],
        ])->values()->all();
    }

    public const TIPOS_EPIC = ['natural' => 'Color natural', 'enhanced' => 'Color realzado'];

    public static function epic(string $tipo = 'natural', ?Carbon $fecha = null): array
    {
        $tipo = isset(self::TIPOS_EPIC[$tipo]) ? $tipo : 'natural';
        $url = 'https://epic.gsfc.nasa.gov/api/'.$tipo.($fecha ? '/date/'.$fecha->format('Y-m-d') : '');
        $r = Cliente::json('epic', $url, [], $fecha && $fecha->lt(now()->subDays(3)) ? 30 * 86400 : 3 * 3600);
        $fotos = [];
        foreach ((array) $r['datos'] as $x) {
            if (!is_array($x) || empty($x['image']) || !preg_match('/^[\w-]+$/', (string) $x['image'])) {
                continue;
            }
            try {
                $f = Carbon::parse($x['date'], 'UTC');
            } catch (\Throwable) {
                continue;
            }
            $ruta = 'https://epic.gsfc.nasa.gov/archive/'.$tipo.'/'.$f->format('Y/m/d');
            $fotos[] = [
                'id' => $x['image'],
                'fecha' => $f->toIso8601String(),
                'titulo' => (string) ($x['caption'] ?? ''),
                'lat' => isset($x['centroid_coordinates']['lat']) ? round((float) $x['centroid_coordinates']['lat'], 2) : null,
                'lon' => isset($x['centroid_coordinates']['lon']) ? round((float) $x['centroid_coordinates']['lon'], 2) : null,
                'mini' => $ruta.'/thumbs/'.$x['image'].'.jpg',
                'imagen' => $ruta.'/jpg/'.$x['image'].'.jpg',
                'hd' => $ruta.'/png/'.$x['image'].'.png',
            ];
        }
        if (!$fotos) {
            throw new RuntimeException('EPIC no tiene fotos para esa fecha. Pruebe con otra.');
        }

        return ['tipo' => $tipo, 'fotos' => $fotos, 'desactualizado' => $r['desactualizado']];
    }

    public static function epicFechas(string $tipo = 'natural'): array
    {
        $tipo = isset(self::TIPOS_EPIC[$tipo]) ? $tipo : 'natural';
        $r = Cliente::json('epic', 'https://epic.gsfc.nasa.gov/api/'.$tipo.'/available', [], 6 * 3600);
        $f = array_values(array_filter((array) $r['datos'], fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)));
        rsort($f);

        return array_slice($f, 0, 400);
    }

    public const CATEGORIAS = [
        'wildfires' => ['Incendios forestales', 'flame', '#ef4444'],
        'severeStorms' => ['Tormentas severas', 'cloud-lightning', '#6366f1'],
        'volcanoes' => ['Volcanes', 'mountain', '#f97316'],
        'seaLakeIce' => ['Hielo marino y de lagos', 'snowflake', '#38bdf8'],
        'earthquakes' => ['Terremotos', 'activity', '#a16207'],
        'floods' => ['Inundaciones', 'waves', '#2563eb'],
        'landslides' => ['Deslizamientos', 'triangle-alert', '#92400e'],
        'drought' => ['Sequías', 'sun-dim', '#d97706'],
        'dustHaze' => ['Polvo y bruma', 'wind', '#a8a29e'],
        'manmade' => ['Causados por personas', 'factory', '#64748b'],
        'snow' => ['Nieve', 'cloud-snow', '#e2e8f0'],
        'tempExtremes' => ['Temperaturas extremas', 'thermometer', '#dc2626'],
        'waterColor' => ['Color del agua', 'droplets', '#14b8a6'],
    ];

    public static function eventos(string $estado = 'open', int $dias = 30, string $categoria = '', int $limite = 400): array
    {
        $q = ['status' => in_array($estado, ['open', 'closed', 'all'], true) ? $estado : 'open', 'days' => max(1, min(365, $dias)), 'limit' => max(10, min(1000, $limite))];
        if ($categoria !== '' && isset(self::CATEGORIAS[$categoria])) {
            $q['category'] = $categoria;
        }
        $r = Cliente::json('eonet', 'https://eonet.gsfc.nasa.gov/api/v3/events', $q, 1800);
        $eventos = [];
        foreach ((array) ($r['datos']['events'] ?? []) as $e) {
            $geo = collect($e['geometry'] ?? [])->filter(fn ($g) => isset($g['coordinates']))->values();
            $ultimo = $geo->last();
            if (!$ultimo) {
                continue;
            }
            [$lon, $lat] = self::punto($ultimo);
            $cat = $e['categories'][0]['id'] ?? '';
            $eventos[] = [
                'id' => (string) ($e['id'] ?? ''),
                'titulo' => (string) ($e['title'] ?? ''),
                'categoria' => $cat,
                'categoria_nombre' => self::CATEGORIAS[$cat][0] ?? (string) ($e['categories'][0]['title'] ?? ''),
                'color' => self::CATEGORIAS[$cat][2] ?? '#94a3b8',
                'fecha' => (string) ($ultimo['date'] ?? ''),
                'inicio' => (string) ($geo->first()['date'] ?? ''),
                'cerrado' => $e['closed'] ?? null,
                'lat' => $lat, 'lon' => $lon,
                'trayectoria' => $geo->count() > 1 ? $geo->map(fn ($g) => array_reverse(self::punto($g)))->take(-60)->values()->all() : [],
                'magnitud' => isset($ultimo['magnitudeValue']) ? trim($ultimo['magnitudeValue'].' '.($ultimo['magnitudeUnit'] ?? '')) : null,
                'fuentes' => collect($e['sources'] ?? [])->map(fn ($s) => ['id' => (string) ($s['id'] ?? ''), 'url' => (string) ($s['url'] ?? '')])
                    ->filter(fn ($s) => preg_match('~^https?://~', $s['url']))->values()->all(),
            ];
        }
        usort($eventos, fn ($a, $b) => strcmp($b['fecha'], $a['fecha']));
        $porCategoria = collect($eventos)->groupBy('categoria')->map(fn ($g, $k) => ['clave' => $k, 'nombre' => self::CATEGORIAS[$k][0] ?? $k, 'color' => self::CATEGORIAS[$k][2] ?? '#94a3b8', 'total' => $g->count()])->sortByDesc('total')->values()->all();

        return ['eventos' => $eventos, 'por_categoria' => $porCategoria, 'desactualizado' => $r['desactualizado']];
    }

    /** [lon, lat] de un punto o del centro aproximado de un polígono. */
    private static function punto(array $g): array
    {
        $c = $g['coordinates'];
        if (($g['type'] ?? 'Point') === 'Point') {
            return [(float) $c[0], (float) $c[1]];
        }
        $anillo = $c[0] ?? [];
        $n = max(1, count($anillo));

        return [array_sum(array_column($anillo, 0)) / $n, array_sum(array_column($anillo, 1)) / $n];
    }
}
