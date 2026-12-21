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

        // Envío por la API de WhatsApp: al personal con teléfono (jefe primero) o a otro número.
        $destinos = Avisos::personal();
        [$waListo, $waMotivo] = Avisos::estadoWhatsApp('rec_resumen');

        return view('reciclaje.mensajes.index', compact('fecha', 'solventes', 'smsResumen', 'responsables', 'smsPichingas', 'destinos', 'waListo', 'waMotivo'));
    }

    /** Manda ese mensaje (el texto tal como está en pantalla) por la API de WhatsApp. */
    public function whatsapp(Request $request, Avisos $avisos)
    {
        $d = $request->validate([
            'textos' => 'required|array|min:1|max:30', 'textos.*' => 'required|string|max:4096',
            'para' => ['required', 'string', 'regex:/^(p:\d+|otro)$/'],
            'telefono' => ['required_if:para,otro', 'nullable', 'string', 'max:30', 'regex:/^[+\d\s()-]{8,30}$/'],
            'fecha' => 'nullable|date',
        ], ['textos.required' => 'Marque al menos un mensaje.', 'telefono.required_if' => 'Escriba el número.', 'telefono.regex' => 'Escriba el número con código de país, por ejemplo +506 8888 8888.']);
        if ($d['para'] === 'otro') {
            $para = [['nombre' => '', 'telefono' => trim($d['telefono'])]];
        } else {
            $p = collect(Avisos::personal())->firstWhere('personal_id', (int) substr($d['para'], 2));
            abort_unless($p, 422, 'Esa persona no tiene teléfono en Personal.');
            $para = [['nombre' => $p['nombre'], 'telefono' => $p['telefono']]];
        }
        try {
            $res = $avisos->enviarTextos(Reciclaje::negocio(), $request->filled('fecha') ? Carbon::parse($d['fecha']) : now(), $d['textos'], $request->user(), $para);
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'mensaje' => $e->getMessage()], 422);
        }
        $ok = collect($res)->every(fn ($x) => $x['ok']);

        return response()->json(['ok' => $ok, 'mensaje' => collect($res)->map(fn ($x) => $x['nombre'].': '.$x['detalle'])->implode("\n")], $ok ? 200 : 422);
    }
}
