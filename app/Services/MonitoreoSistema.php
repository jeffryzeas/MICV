<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

class MonitoreoSistema
{
    protected function leer(string $archivo): string
    {
        return (string) @file_get_contents($archivo);
    }

    public function memoria(): array
    {
        preg_match_all('/^(MemTotal|MemAvailable|SwapTotal|SwapFree):\s+(\d+)\s+kB/m', $this->leer('/proc/meminfo'), $m, PREG_SET_ORDER);
        $v = [];
        foreach ($m as $f) {
            $v[$f[1]] = (int) $f[2] * 1024;
        }
        $total = $v['MemTotal'] ?? 0;
        $disponible = $v['MemAvailable'] ?? 0;

        return ['total' => $total, 'disponible' => $disponible, 'usada' => max(0, $total - $disponible), 'porcentaje' => $total ? round(($total - $disponible) / $total * 100, 1) : null, 'swap_total' => $v['SwapTotal'] ?? 0, 'swap_usada' => max(0, ($v['SwapTotal'] ?? 0) - ($v['SwapFree'] ?? 0))];
    }

    public function servicios(): array
    {
        $unidades = array_values(array_filter(config('monitoreo.servicios', []), fn ($v) => is_string($v) && preg_match('/^[a-zA-Z0-9_.@-]{1,80}$/D', $v)));
        try {
            $p = new Process(['systemctl', 'show', '--no-pager', '--property=Id,LoadState,ActiveState,SubState,MainPID,NRestarts', '--', ...$unidades]);
            $p->setTimeout(3);
            $p->run();
            $salida = $p->getOutput();
        } catch (\Throwable) {
            $salida = '';
        }
        $filas = [];
        foreach (preg_split('/\n\s*\n/', trim($salida)) as $bloque) {
            $v = [];
            foreach (explode("\n", $bloque) as $l) {
                if (str_contains($l, '=')) {
                    [$k,$valor] = explode('=', $l, 2);
                    $v[$k] = $valor;
                }
            }if (! empty($v['Id'])) {
                $filas[] = ['nombre' => $v['Id'], 'estado' => $v['ActiveState'] ?? 'desconocido', 'subestado' => $v['SubState'] ?? '', 'instalado' => ($v['LoadState'] ?? 'not-found') !== 'not-found', 'reinicios' => (int) ($v['NRestarts'] ?? 0)];
            }
        }

        return $filas;
    }

    public function netdata(): array
    {
        // Destino fijo de loopback: la interfaz no admite direcciones de usuario.
        try {
            $r = Http::timeout(2)->connectTimeout(1)->withOptions(['allow_redirects' => false])->get('http://127.0.0.1:19999/api/v1/data', ['chart' => 'system.cpu', 'after' => -120, 'points' => 30, 'format' => 'json']);
            $bytes = $r->body();
            if (! $r->ok() || strlen($bytes) > 262144) {
                return ['activo' => false, 'cpu' => null, 'serie' => []];
            }$d = json_decode($bytes, true);
            if (! is_array($d) || ! is_array($d['labels'] ?? null) || ! is_array($d['data'] ?? null)) {
                return ['activo' => false, 'cpu' => null, 'serie' => []];
            }$labels = $d['labels'];
            $idle = array_search('idle', $labels, true);
            $serie = [];
            foreach (array_slice($d['data'] ?? [], 0, 30) as $fila) {
                if (! is_array($fila) || ! isset($fila[0])) {
                    continue;
                }$cpu = $idle !== false && isset($fila[$idle]) ? 100 - (float) $fila[$idle] : array_sum(array_map('floatval', array_slice($fila, 1)));
                $serie[] = ['tiempo' => (int) $fila[0], 'cpu' => round(max(0, min(100, $cpu)), 1)];
            }

            return ['activo' => true, 'cpu' => $serie[0]['cpu'] ?? null, 'serie' => array_reverse($serie)];
        } catch (\Throwable) {
            return ['activo' => false, 'cpu' => null, 'serie' => []];
        }
    }

    public function estado(): array
    {
        return Cache::remember('monitoreo:estado', 5, function () {
            $total = @disk_total_space(base_path());
            $libre = @disk_free_space(base_path());
            $colas = [];
            try {
                if (Schema::hasTable('jobs')) {
                    $colas = DB::table('jobs')->selectRaw('queue, count(*) as total')->groupBy('queue')->pluck('total', 'queue')->map(fn ($v) => (int) $v)->all();
                }$fallidos = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
                $db = true;
            } catch (\Throwable) {
                $db = false;
                $fallidos = null;
            }
            $uptime = explode(' ', trim($this->leer('/proc/uptime')))[0] ?? 0;

            return ['actualizado' => now()->timezone('America/Costa_Rica')->format('d/m/Y h:i:s A'), 'memoria' => $this->memoria(), 'disco' => ['total' => $total ?: 0, 'libre' => $libre ?: 0, 'porcentaje' => $total ? round(($total - $libre) / $total * 100, 1) : null], 'carga' => function_exists('sys_getloadavg') ? sys_getloadavg() : [], 'encendido_segundos' => (int) (float) $uptime, 'servicios' => $this->servicios(), 'colas' => $colas, 'trabajos_fallidos' => $fallidos, 'base_datos' => $db, 'netdata' => $this->netdata()];
        });
    }
}
