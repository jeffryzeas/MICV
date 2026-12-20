<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Solvente;
use App\Models\Reciclaje\SolventeConsumo;
use App\Models\Reciclaje\PichingaMovimiento;
use App\Support\Reciclaje\Sms;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class MensajeController extends Controller
{
    public function index(Request $request)
    {
        $fecha = $request->filled('fecha') ? Carbon::parse($request->fecha) : now();

        // Solventes activos (cada uno con su SMS de consumo)
        // Activos + los finalizados ESE día (para que salgan una última vez con su saldo).
        $solventes = Solvente::where(function ($q) use ($fecha) {
            $q->where('estado', 'activo')->orWhereDate('fecha_finalizado', $fecha->format('Y-m-d'));
        })->orderBy('nombre')->get();

        // Resumen del día (SMS maestro)
        $smsResumen = Sms::resumenDia($fecha);

        // Pichingas: responsables para elegir + SMS
        $responsables = PichingaMovimiento::query()->select('responsable')->distinct()->whereNotNull('responsable')->orderBy('responsable')->pluck('responsable');
        $smsPichingas = Sms::pichingas($fecha, $request->responsable);

        return view('reciclaje.mensajes.index', compact('fecha', 'solventes', 'smsResumen', 'responsables', 'smsPichingas'));
    }
}
