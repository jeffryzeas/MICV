<?php

namespace App\Services\Nasa;

use Illuminate\Support\Carbon;

/** Clima espacial (DONKI): llamaradas, eyecciones de masa coronal, tormentas geomagnéticas y avisos. */
class ClimaEspacial
{
    public const TIPOS = [
        'FLR' => 'Llamaradas solares',
        'CME' => 'Eyecciones de masa coronal',
        'GST' => 'Tormentas geomagnéticas',
        'SEP' => 'Partículas solares energéticas',
        'IPS' => 'Choques interplanetarios',
        'notifications' => 'Avisos del centro de clima espacial',
    ];

    private static function pedir(string $tipo, Carbon $desde, Carbon $hasta): array
    {
        $q = ['startDate' => $desde->format('Y-m-d'), 'endDate' => $hasta->format('Y-m-d')];
        if ($tipo === 'notifications') {
            $q['type'] = 'all';
        }
        $r = Cliente::json('donki', 'https://api.nasa.gov/DONKI/'.$tipo, $q, $hasta->lt(now()->subDays(2)) ? 7 * 86400 : 3600, true);

        return [is_array($r['datos']) ? $r['datos'] : [], $r['desactualizado']];
    }

    public static function eventos(string $tipo, Carbon $desde, Carbon $hasta): array
    {
        $tipo = isset(self::TIPOS[$tipo]) ? $tipo : 'FLR';
        [$datos, $viejo] = self::pedir($tipo, $desde, $hasta);
        $lista = array_values(array_filter(array_map(fn ($x) => is_array($x) ? self::normalizar($tipo, $x) : null, $datos)));
        usort($lista, fn ($a, $b) => strcmp($b['inicio'] ?? '', $a['inicio'] ?? ''));

        return ['tipo' => $tipo, 'nombre' => self::TIPOS[$tipo], 'eventos' => $lista, 'desactualizado' => $viejo];
    }

    private static function link(?string $u): ?string
    {
        return $u && preg_match('~^https?://[\w.-]*nasa\.gov/~i', $u) ? preg_replace('~^http://~i', 'https://', $u) : null;
    }

    public static function normalizar(string $tipo, array $x): ?array
    {
        switch ($tipo) {
            case 'FLR':
                $clase = (string) ($x['classType'] ?? '');

                return [
                    'id' => (string) ($x['flrID'] ?? ''), 'inicio' => $x['beginTime'] ?? null, 'pico' => $x['peakTime'] ?? null, 'fin' => $x['endTime'] ?? null,
                    'clase' => $clase, 'nivel' => self::nivelLlamarada($clase), 'intensidad' => self::intensidad($clase),
                    'region' => $x['activeRegionNum'] ?? null, 'ubicacion' => $x['sourceLocation'] ?? null, 'enlace' => self::link($x['link'] ?? null),
                ];
            case 'GST':
                $kp = collect($x['allKpIndex'] ?? [])->max('kpIndex');

                return [
                    'id' => (string) ($x['gstID'] ?? ''), 'inicio' => $x['startTime'] ?? null, 'kp' => $kp !== null ? (float) $kp : null,
                    'escala' => self::escalaG($kp), 'lecturas' => collect($x['allKpIndex'] ?? [])->map(fn ($k) => ['hora' => $k['observedTime'] ?? null, 'kp' => (float) ($k['kpIndex'] ?? 0)])->values()->all(),
                    'enlace' => self::link($x['link'] ?? null),
                ];
            case 'CME':
                $an = collect($x['cmeAnalyses'] ?? [])->firstWhere('isMostAccurate', true) ?? ($x['cmeAnalyses'][0] ?? null);
                $tierra = collect($x['cmeAnalyses'] ?? [])->flatMap(fn ($a) => $a['enlilList'] ?? [])->contains(fn ($e) => !empty($e['isEarthGB']) || !empty($e['estimatedShockArrivalTime']));

                return [
                    'id' => (string) ($x['activityID'] ?? ''), 'inicio' => $x['startTime'] ?? null,
                    'velocidad' => isset($an['speed']) ? (float) $an['speed'] : null, 'tipo' => $an['type'] ?? null,
                    'angulo' => isset($an['halfAngle']) ? (float) $an['halfAngle'] : null,
                    'hacia_tierra' => $tierra, 'nota' => mb_substr(trim((string) ($x['note'] ?? '')), 0, 600),
                    'enlace' => self::link($x['link'] ?? null),
                ];
            case 'SEP':
                return ['id' => (string) ($x['sepID'] ?? ''), 'inicio' => $x['eventTime'] ?? null, 'instrumentos' => collect($x['instruments'] ?? [])->pluck('displayName')->filter()->values()->all(), 'enlace' => self::link($x['link'] ?? null)];
            case 'IPS':
                return ['id' => (string) ($x['activityID'] ?? ''), 'inicio' => $x['eventTime'] ?? null, 'lugar' => $x['location'] ?? null, 'enlace' => self::link($x['link'] ?? null)];
            case 'notifications':
                return [
                    'id' => (string) ($x['messageID'] ?? ''), 'inicio' => $x['messageIssueTime'] ?? null, 'tipo' => (string) ($x['messageType'] ?? ''),
                    'texto' => mb_substr(trim((string) ($x['messageBody'] ?? '')), 0, 2500), 'enlace' => self::link($x['messageURL'] ?? null),
                ];
        }

        return null;
    }

    public static function nivelLlamarada(string $clase): string
    {
        return match (strtoupper(substr($clase, 0, 1))) {
            'X' => 'Extrema (X)', 'M' => 'Fuerte (M)', 'C' => 'Moderada (C)', 'B' => 'Débil (B)', 'A' => 'Mínima (A)', default => 'Sin clase',
        };
    }

    /** Intensidad comparable: A1=1 … X10=10^5. */
    public static function intensidad(string $clase): float
    {
        if (!preg_match('/^([ABCMX])(\d+(?:\.\d+)?)/i', $clase, $m)) {
            return 0;
        }

        return (float) $m[2] * 10 ** (['A' => 0, 'B' => 1, 'C' => 2, 'M' => 3, 'X' => 4][strtoupper($m[1])]);
    }

    public static function escalaG(?float $kp): ?string
    {
        if ($kp === null || $kp < 5) {
            return $kp === null ? null : 'Sin tormenta';
        }

        return 'G'.min(5, (int) floor($kp) - 4).' · '.['', 'Menor', 'Moderada', 'Fuerte', 'Severa', 'Extrema'][min(5, (int) floor($kp) - 4)];
    }

    public static function resumen(int $dias = 30): array
    {
        $hasta = now();
        $desde = now()->subDays($dias);
        $flr = self::eventos('FLR', $desde, $hasta)['eventos'];
        $gst = self::eventos('GST', $desde, $hasta)['eventos'];
        $cme = self::eventos('CME', $desde, $hasta)['eventos'];
        $fuerte = collect($flr)->sortByDesc('intensidad')->first();

        return [
            'dias' => $dias,
            'llamaradas' => count($flr),
            'llamaradas_x' => collect($flr)->filter(fn ($f) => str_starts_with($f['clase'], 'X'))->count(),
            'llamaradas_m' => collect($flr)->filter(fn ($f) => str_starts_with($f['clase'], 'M'))->count(),
            'mas_fuerte' => $fuerte,
            'tormentas' => count($gst),
            'kp_max' => collect($gst)->max('kp'),
            'escala_max' => self::escalaG(collect($gst)->max('kp')),
            'eyecciones' => count($cme),
            'eyecciones_tierra' => collect($cme)->where('hacia_tierra', true)->count(),
            'cme_rapida' => collect($cme)->sortByDesc('velocidad')->first(),
            'por_dia' => collect(range($dias - 1, 0))->map(function ($i) use ($flr) {
                $f = now()->subDays($i)->format('Y-m-d');
                $del = collect($flr)->filter(fn ($x) => str_starts_with((string) $x['inicio'], $f));

                return ['fecha' => $f, 'total' => $del->count(), 'max' => (float) $del->max('intensidad')];
            })->values()->all(),
        ];
    }
}
