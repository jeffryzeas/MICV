<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Services\RegistroVps;
use Illuminate\Http\Request;

/** Errores del servidor donde corre Mi CV (solo administrador, solo lectura). */
class ErrorVpsController extends Controller
{
    public function index(Request $r, RegistroVps $registro)
    {
        abort_unless($r->user()->esAdmin(), 403);
        $f = $r->validate(['categoria' => 'nullable|string|max:20', 'nivel' => 'nullable|string|max:20', 'q' => 'nullable|string|max:100']);
        $d = $registro->leer();
        $todos = $d['eventos'];
        $hoy = strtotime('-24 hours');
        $lista = array_values(array_filter($todos, fn ($e) => (empty($f['categoria']) || $e['categoria'] === $f['categoria'])
            && match ($f['nivel'] ?? '') { '' => $e['nivel'] !== 'info' || !empty($f['categoria']) || !empty($f['q']), 'todos' => true, default => $e['nivel'] === $f['nivel'] }
            && (empty($f['q']) || mb_stripos($e['mensaje'].' '.$e['servicio'], $f['q']) !== false)));

        return response()->view('admin.errores-vps', [
            'd' => $d, 'lista' => array_slice($lista, 0, 200), 'total' => count($lista), 'f' => $f + ['categoria' => '', 'nivel' => '', 'q' => ''],
            'porCategoria' => array_count_values(array_column($todos, 'categoria')),
            'nuevos' => count(array_filter($todos, fn ($e) => $e['nuevo'])),
            'graves' => count(array_filter($todos, fn ($e) => in_array($e['nivel'], ['critico', 'error'], true) && $e['ultima'] >= $hoy)),
            'intentos' => array_sum(array_map(fn ($e) => $e['servicio'] === 'ssh' && $e['categoria'] === 'seguridad' ? $e['veces'] : 0, $todos)),
            'ultimoAcceso' => collect($todos)->first(fn ($e) => $e['categoria'] === 'acceso'),
            'consejos' => $d['instalado'] ? $registro->consejos($d['situacion'], $todos) : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function visto(Request $r, RegistroVps $registro)
    {
        abort_unless($r->user()->esAdmin(), 403);
        $registro->marcarVisto();
        cache()->forget('vps:pendientes');
        Actividad::registrar('errores_vps_vistos');

        return back()->with('mensaje', 'Listo. Solo se avisará de lo nuevo.');
    }
}
