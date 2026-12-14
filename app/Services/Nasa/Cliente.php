<?php

namespace App\Services\Nasa;

use App\Models\Configuracion;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente de las APIs de la NASA y del JPL.
 * - Guarda cada respuesta en caché (cada sección con su tiempo) para gastar pocas consultas.
 * - Si la NASA falla o se agota el límite, devuelve la última copia buena (marcada como «desactualizada»).
 * - Anota el límite y lo que queda (cabeceras X-RateLimit de api.nasa.gov) y el uso por servicio y día.
 */
class Cliente
{
    public const SERVICIOS = [
        'apod' => ['Foto del día (science.nasa.gov)', false],
        'neows' => ['Asteroides NeoWs (api.nasa.gov)', true],
        'jpl' => ['JPL: acercamientos, bólidos y riesgo (ssd-api.jpl.nasa.gov)', false],
        'epic' => ['EPIC: la Tierra completa (epic.gsfc.nasa.gov)', false],
        'eonet' => ['EONET: eventos naturales (eonet.gsfc.nasa.gov)', false],
        'donki' => ['DONKI: clima espacial (api.nasa.gov)', true],
        'imagenes' => ['Biblioteca de imágenes y videos (images-api.nasa.gov)', false],
        'exoplanetas' => ['Archivo de exoplanetas (exoplanetarchive.ipac.caltech.edu)', false],
    ];

    public static function llave(): string
    {
        $c = Configuracion::actualSegura();
        $k = $c?->nasa_api_key ?: config('services.nasa.key');

        return filled($k) ? (string) $k : 'DEMO_KEY';
    }

    public static function usaDemo(): bool
    {
        return self::llave() === 'DEMO_KEY';
    }

    /**
     * GET JSON con caché. $conLlave agrega api_key (solo para api.nasa.gov).
     *
     * @return array{datos:mixed, cabeceras:array, desactualizado:bool, guardado:string}
     */
    public static function json(string $servicio, string $url, array $query = [], int $segundos = 3600, bool $conLlave = false): array
    {
        $base = md5($url.'?'.http_build_query($query));
        $clave = 'nasa:c:'.self::versionCache().':'.$base;
        $copiaK = 'nasa:copia:'.$base;
        if ($hit = Cache::get($clave)) {
            return $hit + ['desactualizado' => false];
        }
        try {
            $r = self::pedir($servicio, $url, $conLlave ? $query + ['api_key' => self::llave()] : $query);
            $res = [
                'datos' => $r->json(),
                'cabeceras' => array_filter([
                    'total' => $r->header('X-WP-Total'),
                    'paginas' => $r->header('X-WP-TotalPages'),
                ]),
                'guardado' => now()->toIso8601String(),
            ];
            Cache::put($clave, $res, $segundos);
            Cache::put($copiaK, $res, now()->addDays(10));

            return $res + ['desactualizado' => false];
        } catch (RuntimeException $e) {
            if ($copia = Cache::get($copiaK)) {
                return $copia + ['desactualizado' => true, 'aviso' => $e->getMessage()];
            }
            throw $e;
        }
    }

    private static function pedir(string $servicio, string $url, array $query): Response
    {
        self::anotar($servicio, 'consultas');
        try {
            $r = Http::timeout(15)->connectTimeout(6)->acceptJson()
                ->withHeaders(['User-Agent' => 'MiCV-NASA/1.0 (+'.config('app.url').')'])
                ->retry(2, 400, fn ($e) => $e instanceof ConnectionException, throw: false)
                ->get($url, $query);
        } catch (ConnectionException $e) {
            self::fallo($servicio, 'Sin conexión con la NASA');
            throw new RuntimeException('No se pudo conectar con la NASA. Intente de nuevo en un momento.', 0, $e);
        }
        if ($r->header('X-RateLimit-Limit') !== '' && $r->header('X-RateLimit-Limit') !== null) {
            Cache::forever('nasa:limite', [
                'limite' => (int) $r->header('X-RateLimit-Limit'),
                'quedan' => (int) $r->header('X-RateLimit-Remaining'),
                'demo' => self::usaDemo(),
                'cuando' => now()->toIso8601String(),
            ]);
        }
        if ($r->status() === 429) {
            self::fallo($servicio, 'Límite agotado (429)');
            throw new RuntimeException(self::usaDemo()
                ? 'Se agotó el límite de la llave de prueba DEMO_KEY (30 consultas por hora). El administrador puede poner una llave propia gratis en Configuración del módulo NASA.'
                : 'Se agotó el límite de consultas de la llave de la NASA por esta hora. Intente más tarde.');
        }
        if (in_array($r->status(), [401, 403], true) && str_contains($url, 'api.nasa.gov')) {
            self::fallo($servicio, 'Llave rechazada ('.$r->status().')');
            throw new RuntimeException('La NASA rechazó la llave de la API. Revísela en Configuración del módulo NASA.');
        }
        if ($r->failed() || !is_array($r->json())) {
            self::fallo($servicio, 'Error '.$r->status());
            throw new RuntimeException($r->status() === 404 ? 'La NASA no tiene datos para esa consulta.' : 'La NASA no respondió bien (error '.$r->status().'). Intente más tarde.');
        }
        Cache::put('nasa:estado:'.$servicio, ['ok' => true, 'cuando' => now()->toIso8601String(), 'nota' => 'Respondió bien'], now()->addDays(30));

        return $r;
    }

    private static function anotar(string $servicio, string $que): void
    {
        $k = 'nasa:uso:'.now()->format('Y-m-d').':'.$servicio.':'.$que;
        Cache::add($k, 0, now()->addDays(8));
        Cache::increment($k);
    }

    private static function fallo(string $servicio, string $nota): void
    {
        self::anotar($servicio, 'errores');
        Cache::put('nasa:estado:'.$servicio, ['ok' => false, 'cuando' => now()->toIso8601String(), 'nota' => $nota], now()->addDays(30));
    }

    /** Uso de los últimos $dias días: [fecha => [servicio => [consultas, errores]]]. */
    public static function uso(int $dias = 7): array
    {
        $out = [];
        for ($i = $dias - 1; $i >= 0; $i--) {
            $f = now()->subDays($i)->format('Y-m-d');
            foreach (array_keys(self::SERVICIOS) as $s) {
                $out[$f][$s] = [(int) Cache::get("nasa:uso:$f:$s:consultas", 0), (int) Cache::get("nasa:uso:$f:$s:errores", 0)];
            }
        }

        return $out;
    }

    public static function estado(): array
    {
        return collect(self::SERVICIOS)->mapWithKeys(fn ($v, $k) => [$k => Cache::get('nasa:estado:'.$k)])->all();
    }

    public static function limite(): ?array
    {
        return Cache::get('nasa:limite');
    }

    public static function versionCache(): int
    {
        return (int) Cache::get('nasa:version', 1);
    }

    /** «Vaciar caché»: las próximas consultas van a la NASA (las copias de respaldo se conservan). */
    public static function vaciar(): void
    {
        Cache::forever('nasa:version', self::versionCache() + 1);
    }
}
