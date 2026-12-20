<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;
use App\Models\Cyber;
use App\Support\Reciclaje;
use Illuminate\Http\Request;

/** Panel de la recicladora (antes el dashboard de REI). */
class InicioController extends Controller
{
    public function index()
    {
        // Alertas de inventario (lo que está por agotarse)
        $alertas = collect();
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('rec_insumos')) {
                foreach (\App\Models\Reciclaje\Insumo::all() as $i) {
                    if ($i->porAgotarse()) {
                        $alertas->push(['tipo' => 'Insumo', 'codigo' => $i->codigo, 'nombre' => $i->nombre, 'valor' => rtrim(rtrim(number_format($i->stock(), 2), '0'), '.') . ' ' . $i->unidad, 'url' => route('reciclaje.insumos.show', $i)]);
                    }
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('rec_pinturas')) {
                foreach (\App\Models\Reciclaje\Pintura::where('estado', 'activo')->get() as $pt) {
                    if ($pt->porAgotarse()) {
                        $alertas->push(['tipo' => 'Pintura', 'codigo' => $pt->codigo, 'nombre' => $pt->nombre, 'valor' => rtrim(rtrim(number_format($pt->disponible(), 2), '0'), '.') . ' cub', 'url' => route('reciclaje.pinturas.show', $pt)]);
                    }
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('rec_solventes')) {
                foreach (\App\Models\Reciclaje\Solvente::where('estado', 'activo')->get() as $sv) {
                    if ($sv->disponible() <= 5) {
                        $alertas->push(['tipo' => 'Solvente', 'codigo' => $sv->codigo, 'nombre' => $sv->nombre, 'valor' => rtrim(rtrim(number_format($sv->disponible(), 2), '0'), '.') . ' gal', 'url' => route('reciclaje.solventes.show', $sv)]);
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        $cumpleHoy = Reciclaje::puede('rec_cumpleanos')
            ? app(\App\Services\Reciclaje\ResumenDia::class)->cumpleanosDe(\App\Services\Reciclaje\Avisos::ahora(Reciclaje::negocio()))
            : [];

        return view('reciclaje.inicio', [
        'cumpleHoy' => $cumpleHoy,
            'totBoletas'      => \App\Models\Reciclaje\Boleta::count(),
            'totOrdenes'      => \App\Models\Reciclaje\OrdenTrabajo::count(),
            'totPendientes'   => \App\Models\Reciclaje\OrdenTrabajo::where('estado', 'pendiente')->count(),
            'totDespachos'    => \App\Models\Reciclaje\Despacho::count(),
            'totCertificados' => \App\Models\Reciclaje\Certificado::count(),
            'totEtiquetas'    => \App\Models\Reciclaje\Etiqueta::count(),
            'despMes'         => \App\Models\Reciclaje\Despacho::whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count(),
            'despRuta'        => \App\Models\Reciclaje\Despacho::where('estado', 'parcial')->count(),
            'despTerminados'  => \App\Models\Reciclaje\Despacho::where('estado', 'completo')->count(),
            'ultimosDespachos'=> \App\Models\Reciclaje\Despacho::with('ordenTrabajo')->orderByDesc('id')->limit(5)->get(),
            'alertas'         => $alertas,
            'invSolventes'    => \Illuminate\Support\Facades\Schema::hasTable('rec_solventes') ? \App\Models\Reciclaje\Solvente::where('estado', 'activo')->count() : 0,
            'invPinturas'     => \Illuminate\Support\Facades\Schema::hasTable('rec_pinturas') ? \App\Models\Reciclaje\Pintura::where('estado', 'activo')->count() : 0,
            'pinturasPanel'   => \Illuminate\Support\Facades\Schema::hasTable('rec_pinturas') ? \App\Models\Reciclaje\Pintura::orderBy('nombre')->get() : collect(),
            'invInsumos'      => \Illuminate\Support\Facades\Schema::hasTable('rec_insumos') ? \App\Models\Reciclaje\Insumo::count() : 0,
            'invDesechos'     => \Illuminate\Support\Facades\Schema::hasTable('rec_desechos') ? \App\Models\Reciclaje\Desecho::whereMonth('fecha', now()->month)->whereYear('fecha', now()->year)->count() : 0,
            'invPichingas'    => \Illuminate\Support\Facades\Schema::hasTable('rec_pichinga_movimientos') ? (int) \App\Models\Reciclaje\PichingaMovimiento::where('movimiento', 'lavada')->whereDate('fecha', now()->toDateString())->sum('cantidad') : 0,
        ]);

    }

    /** El administrador del sistema elige con qué recicladora trabajar. */
    public function negocio(Request $r, Cyber $cyber)
    {
        abort_unless(Reciclaje::habilitados($cyber) !== [], 404);
        $r->session()->put('reciclaje_negocio', $cyber->id);

        return redirect()->route('reciclaje.inicio')->with('ok', 'Trabajando con '.$cyber->nombre.'.');
    }
}
