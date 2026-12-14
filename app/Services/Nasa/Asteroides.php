<?php

namespace App\Services\Nasa;

use Illuminate\Support\Carbon;
use RuntimeException;

/** Asteroides cercanos (NeoWs), acercamientos y riesgo de impacto (JPL CAD y Sentry) y bólidos (JPL Fireball). */
class Asteroides
{
    public const AU_KM = 149597870.7;

    public const LD_KM = 384400;

    public static function semana(Carbon $inicio): array
    {
        $fin = $inicio->copy()->addDays(6);
        $r = Cliente::json('neows', 'https://api.nasa.gov/neo/rest/v1/feed', [
            'start_date' => $inicio->format('Y-m-d'), 'end_date' => $fin->format('Y-m-d'),
        ], $fin->lt(now()->subDay()) ? 7 * 86400 : 3 * 3600, true);
        $lista = [];
        foreach (($r['datos']['near_earth_objects'] ?? []) as $dia => $objs) {
            foreach ((array) $objs as $o) {
                $a = self::objeto($o);
                if ($a) {
                    $lista[] = $a;
                }
            }
        }
        usort($lista, fn ($a, $b) => $a['cuando'] <=> $b['cuando']);
        $porDia = [];
        for ($d = $inicio->copy(); $d->lte($fin); $d->addDay()) {
            $f = $d->format('Y-m-d');
            $hoy = array_filter($lista, fn ($a) => str_starts_with($a['fecha'], $f));
            $porDia[] = ['fecha' => $f, 'total' => count($hoy), 'peligrosos' => count(array_filter($hoy, fn ($a) => $a['peligroso']))];
        }
        $masCerca = $lista ? collect($lista)->sortBy('distancia_km')->first() : null;

        return [
            'desde' => $inicio->format('Y-m-d'),
            'hasta' => $fin->format('Y-m-d'),
            'asteroides' => $lista,
            'por_dia' => $porDia,
            'resumen' => [
                'total' => count($lista),
                'peligrosos' => count(array_filter($lista, fn ($a) => $a['peligroso'])),
                'mas_cerca' => $masCerca,
                'mas_rapido' => $lista ? collect($lista)->sortByDesc('velocidad_kms')->first() : null,
                'mas_grande' => $lista ? collect($lista)->sortByDesc('diametro_max')->first() : null,
            ],
            'desactualizado' => $r['desactualizado'],
        ];
    }

    private static function objeto(array $o): ?array
    {
        $ap = collect($o['close_approach_data'] ?? [])->firstWhere('orbiting_body', 'Earth') ?? ($o['close_approach_data'][0] ?? null);
        if (!$ap) {
            return null;
        }
        $km = (float) ($ap['miss_distance']['kilometers'] ?? 0);
        $d = $o['estimated_diameter']['meters'] ?? [];

        return [
            'id' => (string) ($o['id'] ?? $o['neo_reference_id'] ?? ''),
            'nombre' => trim((string) preg_replace('/^\((.*)\)$/', '$1', trim((string) ($o['name'] ?? '')))),
            'magnitud' => isset($o['absolute_magnitude_h']) ? round((float) $o['absolute_magnitude_h'], 1) : null,
            'diametro_min' => round((float) ($d['estimated_diameter_min'] ?? 0)),
            'diametro_max' => round((float) ($d['estimated_diameter_max'] ?? 0)),
            'peligroso' => (bool) ($o['is_potentially_hazardous_asteroid'] ?? false),
            'sentry' => (bool) ($o['is_sentry_object'] ?? false),
            'fecha' => self::fechaNeo($ap),
            'cuando' => (int) ($ap['epoch_date_close_approach'] ?? 0),
            'velocidad_kmh' => round((float) ($ap['relative_velocity']['kilometers_per_hour'] ?? 0)),
            'velocidad_kms' => round((float) ($ap['relative_velocity']['kilometers_per_second'] ?? 0), 2),
            'distancia_km' => round($km),
            'distancia_lunar' => round((float) ($ap['miss_distance']['lunar'] ?? ($km / self::LD_KM)), 2),
            'jpl' => self::urlSegura($o['nasa_jpl_url'] ?? null),
        ];
    }

    /** NeoWs da «2026-Dec-13 10:42» (UTC): se pasa a «2026-12-13 10:42» para ordenar, agrupar por día y mostrar. */
    private static function fechaNeo(array $a): string
    {
        if (!empty($a['epoch_date_close_approach'])) {
            return Carbon::createFromTimestampMs((int) $a['epoch_date_close_approach'], 'UTC')->format('Y-m-d H:i');
        }
        foreach (['Y-M-d H:i' => $a['close_approach_date_full'] ?? null, 'Y-m-d' => $a['close_approach_date'] ?? null] as $formato => $v) {
            if ($v) {
                try {
                    return Carbon::createFromFormat($formato, $v, 'UTC')->format($formato === 'Y-m-d' ? 'Y-m-d' : 'Y-m-d H:i');
                } catch (\Throwable) {
                }
            }
        }

        return '';
    }

    private static function urlSegura(?string $u): ?string
    {
        return $u && preg_match('~^https?://[\w.-]*(nasa\.gov|caltech\.edu)/~i', $u) ? preg_replace('~^http://~i', 'https://', $u) : null;
    }

    public static function detalle(string $id): array
    {
        if (!preg_match('/^\d{5,10}$/', $id)) {
            throw new RuntimeException('Asteroide no válido.');
        }
        $r = Cliente::json('neows', 'https://api.nasa.gov/neo/rest/v1/neo/'.$id, [], 86400, true);
        $o = $r['datos'];
        $base = self::objeto($o + ['close_approach_data' => array_values(array_filter($o['close_approach_data'] ?? [], fn ($a) => ($a['orbiting_body'] ?? '') === 'Earth' && ($a['epoch_date_close_approach'] ?? 0) >= now()->subYear()->getTimestampMs()))]) ?? [];
        $orb = $o['orbital_data'] ?? [];
        $acercamientos = collect($o['close_approach_data'] ?? [])->where('orbiting_body', 'Earth')->map(fn ($a) => [
            'fecha' => self::fechaNeo($a),
            'cuando' => (int) ($a['epoch_date_close_approach'] ?? 0),
            'distancia_lunar' => round((float) ($a['miss_distance']['lunar'] ?? 0), 2),
            'distancia_km' => round((float) ($a['miss_distance']['kilometers'] ?? 0)),
            'velocidad_kms' => round((float) ($a['relative_velocity']['kilometers_per_second'] ?? 0), 2),
        ]);
        $ahora = now()->getTimestampMs();

        return $base + [
            'nombre_completo' => (string) ($o['name'] ?? ''),
            'orbita' => [
                'clase' => $orb['orbit_class']['orbit_class_type'] ?? null,
                'clase_descripcion' => $orb['orbit_class']['orbit_class_description'] ?? null,
                'excentricidad' => isset($orb['eccentricity']) ? round((float) $orb['eccentricity'], 4) : null,
                'inclinacion' => isset($orb['inclination']) ? round((float) $orb['inclination'], 2) : null,
                'periodo_dias' => isset($orb['orbital_period']) ? round((float) $orb['orbital_period'], 1) : null,
                'perihelio_au' => isset($orb['perihelion_distance']) ? round((float) $orb['perihelion_distance'], 3) : null,
                'afelio_au' => isset($orb['aphelion_distance']) ? round((float) $orb['aphelion_distance'], 3) : null,
                'primera_observacion' => $orb['first_observation_date'] ?? null,
                'ultima_observacion' => $orb['last_observation_date'] ?? null,
                'observaciones' => $orb['observations_used'] ?? null,
            ],
            'proximos' => $acercamientos->where('cuando', '>=', $ahora)->sortBy('cuando')->take(8)->values()->all(),
            'pasados' => $acercamientos->where('cuando', '<', $ahora)->sortByDesc('cuando')->take(5)->values()->all(),
            'desactualizado' => $r['desactualizado'],
        ];
    }

    /** Convierte la respuesta tabular del JPL (fields + data) en filas asociativas. */
    private static function tabla(array $d): array
    {
        $f = $d['fields'] ?? [];

        return array_map(fn ($fila) => array_combine($f, array_pad((array) $fila, count($f), null)), $d['data'] ?? []);
    }

    /** Próximos acercamientos a menos de $ld distancias lunares (JPL CAD). */
    public static function cercanos(int $dias = 60, float $ld = 10): array
    {
        $r = Cliente::json('jpl', 'https://ssd-api.jpl.nasa.gov/cad.api', [
            'date-min' => 'now', 'date-max' => '+'.max(1, min(365, $dias)), 'dist-max' => (string) round($ld * self::LD_KM / self::AU_KM, 5),
            'sort' => 'date', 'diameter' => 'true', 'fullname' => 'true',
        ], 6 * 3600);
        $filas = array_map(fn ($x) => [
            'nombre' => trim((string) ($x['fullname'] ?? $x['des'] ?? '')),
            'designacion' => (string) ($x['des'] ?? ''),
            'fecha' => (string) ($x['cd'] ?? ''),
            'distancia_lunar' => round((float) ($x['dist'] ?? 0) * self::AU_KM / self::LD_KM, 2),
            'distancia_km' => round((float) ($x['dist'] ?? 0) * self::AU_KM),
            'velocidad_kms' => round((float) ($x['v_rel'] ?? 0), 2),
            'magnitud' => isset($x['h']) ? (float) $x['h'] : null,
            'diametro_m' => isset($x['diameter']) && $x['diameter'] !== null ? round((float) $x['diameter'] * 1000) : null,
            // Tamaño aproximado con la magnitud (albedo 0.14) cuando no se conoce el diámetro.
            'diametro_aprox_m' => isset($x['h']) ? round(1329 / sqrt(0.14) * 10 ** (-0.2 * (float) $x['h']) * 1000) : null,
        ], self::tabla($r['datos']));

        return ['acercamientos' => $filas, 'desactualizado' => $r['desactualizado']];
    }

    /** Bólidos (meteoros brillantes) registrados por sensores del gobierno de EE. UU. */
    public static function bolidos(int $limite = 200): array
    {
        $r = Cliente::json('jpl', 'https://ssd-api.jpl.nasa.gov/fireball.api', ['limit' => max(10, min(1000, $limite))], 12 * 3600);
        $filas = [];
        foreach (self::tabla($r['datos']) as $x) {
            $lat = isset($x['lat']) && $x['lat'] !== null ? (float) $x['lat'] * (($x['lat-dir'] ?? 'N') === 'S' ? -1 : 1) : null;
            $lon = isset($x['lon']) && $x['lon'] !== null ? (float) $x['lon'] * (($x['lon-dir'] ?? 'E') === 'W' ? -1 : 1) : null;
            $filas[] = [
                'fecha' => (string) ($x['date'] ?? ''),
                'energia_j' => isset($x['energy']) ? (float) $x['energy'] * 1e10 : null,
                'impacto_kt' => isset($x['impact-e']) ? (float) $x['impact-e'] : null,
                'lat' => $lat, 'lon' => $lon,
                'altitud_km' => isset($x['alt']) && $x['alt'] !== null ? (float) $x['alt'] : null,
                'velocidad_kms' => isset($x['vel']) && $x['vel'] !== null ? (float) $x['vel'] : null,
            ];
        }

        return ['bolidos' => $filas, 'desactualizado' => $r['desactualizado']];
    }

    /** Objetos con alguna probabilidad (muy baja) de impacto en el próximo siglo (JPL Sentry). */
    public static function riesgo(): array
    {
        $r = Cliente::json('jpl', 'https://ssd-api.jpl.nasa.gov/sentry.api', [], 86400);
        $filas = array_map(fn ($x) => [
            'nombre' => trim((string) ($x['fullname'] ?? $x['des'] ?? '')),
            'designacion' => (string) ($x['des'] ?? ''),
            'probabilidad' => isset($x['ip']) ? (float) $x['ip'] : null,
            'palermo' => isset($x['ps_cum']) ? (float) $x['ps_cum'] : (isset($x['ps_max']) ? (float) $x['ps_max'] : null),
            'torino' => isset($x['ts_max']) && $x['ts_max'] !== null ? (int) $x['ts_max'] : 0,
            'diametro_m' => isset($x['diameter']) ? round((float) $x['diameter'] * 1000) : null,
            'impactos' => isset($x['n_imp']) ? (int) $x['n_imp'] : null,
            'periodo' => (string) ($x['range'] ?? ''),
            'ultima_observacion' => (string) ($x['last_obs'] ?? ''),
        ], (array) ($r['datos']['data'] ?? []));
        usort($filas, fn ($a, $b) => ($b['palermo'] ?? -99) <=> ($a['palermo'] ?? -99));

        return ['objetos' => array_slice($filas, 0, 60), 'total' => count($filas), 'desactualizado' => $r['desactualizado']];
    }
}
