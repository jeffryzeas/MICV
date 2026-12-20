<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Solvente;
use App\Models\Reciclaje\SolventeConsumo;
use App\Models\Reciclaje\PichingaMovimiento;
use App\Services\Reciclaje\Avisos;
use App\Support\Reciclaje;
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

        // Envío por la API de WhatsApp a los números del «Reporte diario por WhatsApp».
        $destinos = Avisos::destinos();
        [$waListo, $waMotivo] = Avisos::estadoWhatsApp('rec_resumen');

        return view('reciclaje.mensajes.index', compact('fecha', 'solventes', 'smsResumen', 'responsables', 'smsPichingas', 'destinos', 'waListo', 'waMotivo'));
    }

    /** Manda ese mensaje (el texto tal como está en pantalla) por la API de WhatsApp. */
    public function whatsapp(Request $request, Avisos $avisos)
    {
        $d = $request->validate(['texto' => 'required|string|max:4096', 'fecha' => 'nullable|date', 'destino' => 'nullable|integer|min:0|max:4']);
        try {
            $res = $avisos->enviarTextos(Reciclaje::negocio(), $request->filled('fecha') ? Carbon::parse($d['fecha']) : now(), [$d['texto']], $request->user(),
                isset($d['destino']) ? (int) $d['destino'] : null);
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'mensaje' => $e->getMessage()], 422);
        }
        $ok = collect($res)->every(fn ($x) => $x['ok']);

        return response()->json(['ok' => $ok, 'mensaje' => collect($res)->map(fn ($x) => $x['nombre'].': '.$x['detalle'])->implode("\n")], $ok ? 200 : 422);
    }
}
