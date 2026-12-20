<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;
use App\Models\Reciclaje\Aviso;
use App\Models\Reciclaje\PerfilNegocio;
use App\Services\Reciclaje\Avisos;
use App\Services\Reciclaje\ResumenDia;
use App\Support\Reciclaje;
use Illuminate\Http\Request;

/** Cumpleaños del personal y de los contactos de los clientes, con felicitación por WhatsApp o SMS. */
class CumpleanosController extends Controller
{
    public function index(ResumenDia $resumen)
    {
        $hoy = Avisos::ahora(Reciclaje::negocio())->startOfDay();
        $enviados = Aviso::where('tipo', 'cumple')->where('estado', 'enviado')->whereYear('fecha', $hoy->year)->pluck('referencia')->flip();
        $personas = collect($resumen->cumpleaneros())->map(function ($p) use ($hoy, $enviados) {
            $prox = $p['fecha']->copy()->year($hoy->year);
            if ($p['fecha']->format('m-d') === '02-29' && !$hoy->isLeapYear()) {
                $prox = $hoy->copy()->month(2)->day(28);
            }
            if ($prox->lt($hoy)) {
                $prox->addYear();
            }
            $p['proximo'] = $prox;
            $p['dias'] = (int) $hoy->diffInDays($prox);
            $p['cumple'] = $prox->year - $p['fecha']->year;
            $p['felicitado'] = $enviados->has($p['tipo'].':'.$p['id']);
            $p['texto'] = Avisos::textoCumple($p['nombre']);

            return $p;
        })->sortBy('dias')->values();

        return view('reciclaje.cumpleanos.index', [
            'hoy' => $hoy, 'personas' => $personas,
            'deHoy' => $personas->where('dias', 0)->values(),
            'proximos' => $personas->whereBetween('dias', [1, 30])->values(),
            'porMes' => $personas->groupBy(fn ($p) => (int) $p['fecha']->format('n'))->sortKeys(),
            'perfil' => PerfilNegocio::firstOrCreate([], PerfilNegocio::inicial()),
            'whatsapp' => Avisos::estadoWhatsApp('rec_cumple'),
            'avisos' => Aviso::with('usuario')->where('tipo', 'cumple')->latest('id')->limit(20)->get(),
            'sinFecha' => \App\Models\Reciclaje\Personal::where('activo', true)->whereNull('fecha_nacimiento')->count(),
        ]);
    }

    public function guardar(Request $r)
    {
        $d = $r->validate(['cumple_hora' => 'required|date_format:H:i', 'cumple_mensaje' => 'nullable|string|max:700']);
        PerfilNegocio::firstOrCreate([], PerfilNegocio::inicial())->update([
            'cumple_activo' => $r->boolean('cumple_activo'), 'cumple_hora' => $d['cumple_hora'],
            'cumple_avisar_jefe' => $r->boolean('cumple_avisar_jefe'), 'cumple_mensaje' => trim((string) ($d['cumple_mensaje'] ?? '')) ?: null,
        ]);

        return back()->with('ok', 'Configuración de cumpleaños guardada.');
    }

    public function felicitar(Request $r, ResumenDia $resumen, Avisos $avisos)
    {
        $d = $r->validate(['tipo' => 'required|in:personal,contacto', 'id' => 'required|integer']);
        $p = collect($resumen->cumpleaneros())->first(fn ($x) => $x['tipo'] === $d['tipo'] && $x['id'] === (int) $d['id']);
        abort_unless($p, 404);
        $res = $avisos->felicitar(Reciclaje::negocio(), $p, $r->user());

        return back()->with($res['ok'] ? 'ok' : 'error', $p['nombre'].': '.$res['detalle']);
    }
}
