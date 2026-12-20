<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Pintura;
use App\Models\Reciclaje\PinturaGasto;
use App\Models\Reciclaje\Solvente;
use App\Models\Reciclaje\SolventeConsumo;
use Illuminate\Http\Request;
use App\Support\Reciclaje\Sms;
use Illuminate\Support\Carbon;

class ResumenController extends Controller
{
    public function index(Request $request)
    {
        $fecha = $request->filled('fecha') ? Carbon::parse($request->fecha) : now();
        $f = $fecha->format('Y-m-d');

        // Pintura: disponible total + gastos del día
        $dispPintura = Pintura::where('estado', 'activo')->get()->sum(fn ($p) => $p->disponible());
        $gastosPintura = PinturaGasto::with('pintura')->whereDate('fecha', $f)->get();

        // Thinner (diluir/varios): consumos del día
        $thinnerDia = SolventeConsumo::with('solvente')->whereDate('fecha', $f)
            ->whereHas('solvente', fn ($q) => $q->where('tipo', 'thinner'))->get();

        // Lavado: consumos del día (solventes para lavar)
        $lavadoDia = SolventeConsumo::with('solvente')->whereDate('fecha', $f)
            ->whereHas('solvente', fn ($q) => $q->where('proposito', 'lavar'))->get();

        $sms = Sms::resumenDia($fecha);

        return view('reciclaje.resumen.dia', compact('fecha', 'dispPintura', 'gastosPintura', 'thinnerDia', 'lavadoDia', 'sms'));
    }

}
