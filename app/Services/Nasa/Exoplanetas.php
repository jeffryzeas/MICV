<?php

namespace App\Services\Nasa;

/** Exoplanetas confirmados (NASA Exoplanet Archive, tabla pscomppars por TAP). */
class Exoplanetas
{
    private const COLUMNAS = 'pl_name,hostname,disc_year,discoverymethod,disc_facility,pl_rade,pl_bmasse,pl_orbper,pl_eqt,sy_dist,pl_orbsmax,st_spectype,sy_pnum';

    public const METODOS = [
        'Transit' => 'Tránsito', 'Radial Velocity' => 'Velocidad radial', 'Microlensing' => 'Microlente gravitacional',
        'Imaging' => 'Imagen directa', 'Transit Timing Variations' => 'Variación del tránsito', 'Eclipse Timing Variations' => 'Variación de eclipses',
        'Orbital Brightness Modulation' => 'Modulación de brillo', 'Pulsar Timing' => 'Cronometría de púlsar', 'Astrometry' => 'Astrometría',
        'Pulsation Timing Variations' => 'Variación de pulsaciones', 'Disk Kinematics' => 'Cinemática del disco',
    ];

    public const ORDENES = ['reciente' => 'Descubiertos recientemente', 'cerca' => 'Más cercanos', 'nombre' => 'Nombre', 'tamano' => 'Más grandes', 'parecidos' => 'Más parecidos a la Tierra'];

    /** Todos los planetas (≈6 000 filas), una vez al día. */
    public static function todos(): array
    {
        $r = Cliente::json('exoplanetas', 'https://exoplanetarchive.ipac.caltech.edu/TAP/sync', [
            'query' => 'select '.self::COLUMNAS.' from pscomppars', 'format' => 'json',
        ], 86400);

        return [array_values(array_filter((array) $r['datos'], fn ($p) => is_array($p) && !empty($p['pl_name']))), $r['desactualizado']];
    }

    private static function planeta(array $p): array
    {
        $r = isset($p['pl_rade']) ? (float) $p['pl_rade'] : null;
        $t = isset($p['pl_eqt']) ? (float) $p['pl_eqt'] : null;

        return [
            'nombre' => (string) $p['pl_name'],
            'estrella' => (string) ($p['hostname'] ?? ''),
            'anio' => isset($p['disc_year']) ? (int) $p['disc_year'] : null,
            'metodo' => self::METODOS[$p['discoverymethod'] ?? ''] ?? (string) ($p['discoverymethod'] ?? ''),
            'instalacion' => (string) ($p['disc_facility'] ?? ''),
            'radio_tierras' => $r !== null ? round($r, 2) : null,
            'masa_tierras' => isset($p['pl_bmasse']) ? round((float) $p['pl_bmasse'], 2) : null,
            'periodo_dias' => isset($p['pl_orbper']) ? round((float) $p['pl_orbper'], 2) : null,
            'temperatura_k' => $t !== null ? round($t) : null,
            'temperatura_c' => $t !== null ? round($t - 273.15) : null,
            'distancia_al' => isset($p['sy_dist']) ? round((float) $p['sy_dist'] * 3.26156, 1) : null,
            'distancia_ua' => isset($p['pl_orbsmax']) ? round((float) $p['pl_orbsmax'], 3) : null,
            'tipo_estrella' => (string) ($p['st_spectype'] ?? ''),
            'planetas_sistema' => isset($p['sy_pnum']) ? (int) $p['sy_pnum'] : null,
            'tipo' => self::tipo($r),
            'habitable' => $r !== null && $t !== null && $r <= 2 && $t >= 180 && $t <= 310,
            'parecido' => self::parecido($r, $t),
        ];
    }

    public static function tipo(?float $r): string
    {
        return match (true) {
            $r === null => 'Sin datos de tamaño',
            $r < 1.25 => 'Rocoso tipo Tierra',
            $r < 2 => 'Supertierra',
            $r < 4 => 'Minineptuno',
            $r < 10 => 'Gigante helado',
            default => 'Gigante gaseoso',
        };
    }

    /** Índice simple 0-100 de parecido a la Tierra (tamaño y temperatura). */
    public static function parecido(?float $r, ?float $t): ?int
    {
        if ($r === null || $t === null) {
            return null;
        }
        $sr = 1 - abs($r - 1) / ($r + 1);
        $st = 1 - abs($t - 255) / ($t + 255);

        return (int) round(max(0, ($sr ** 0.57) * ($st ** 5.58)) * 100);
    }

    public static function buscar(string $q = '', string $metodo = '', string $orden = 'reciente', bool $habitables = false, int $pagina = 1): array
    {
        [$todos, $viejo] = self::todos();
        $q = mb_strtolower(trim(mb_substr($q, 0, 60)));
        $lista = collect($todos)
            ->filter(fn ($p) => $q === '' || str_contains(mb_strtolower($p['pl_name'].' '.($p['hostname'] ?? '').' '.($p['disc_facility'] ?? '')), $q))
            ->filter(fn ($p) => $metodo === '' || ($p['discoverymethod'] ?? '') === $metodo)
            ->map(fn ($p) => self::planeta($p))
            ->filter(fn ($p) => !$habitables || $p['habitable']);
        $lista = match ($orden) {
            'cerca' => $lista->sortBy(fn ($p) => $p['distancia_al'] ?? INF),
            'nombre' => $lista->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE),
            'tamano' => $lista->sortByDesc(fn ($p) => $p['radio_tierras'] ?? -1),
            'parecidos' => $lista->sortByDesc(fn ($p) => $p['parecido'] ?? -1),
            default => $lista->sortByDesc(fn ($p) => ($p['anio'] ?? 0) * 100000 - crc32($p['nombre']) % 1000),
        };
        $total = $lista->count();
        $pagina = max(1, $pagina);

        return [
            'planetas' => $lista->slice(($pagina - 1) * 24, 24)->values()->all(),
            'total' => $total, 'pagina' => $pagina, 'paginas' => max(1, (int) ceil($total / 24)), 'desactualizado' => $viejo,
        ];
    }

    public static function resumen(): array
    {
        [$todos, $viejo] = self::todos();
        $p = collect($todos)->map(fn ($x) => self::planeta($x));
        $anio = (int) date('Y');

        return [
            'total' => $p->count(),
            'sistemas' => $p->pluck('estrella')->unique()->count(),
            'este_anio' => $p->where('anio', $anio)->count(),
            'habitables' => $p->where('habitable', true)->count(),
            'mas_cercano' => $p->filter(fn ($x) => $x['distancia_al'])->sortBy('distancia_al')->first(),
            'mas_parecido' => $p->filter(fn ($x) => $x['parecido'] !== null)->sortByDesc('parecido')->first(),
            'por_metodo' => $p->groupBy('metodo')->map->count()->sortDesc()->all(),
            'por_tipo' => $p->groupBy('tipo')->map->count()->sortDesc()->all(),
            'por_anio' => $p->filter(fn ($x) => $x['anio'])->groupBy('anio')->map->count()->sortKeys()->all(),
            'desactualizado' => $viejo,
        ];
    }
}
