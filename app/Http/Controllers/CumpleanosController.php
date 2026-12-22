<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\CumpleFelicitacion;
use App\Services\Cumpleanos;
use Illuminate\Http\Request;

/** Cumpleaños de las personas de los CV: hoy, próximos días y todo el año; felicitar por WhatsApp o copiar el SMS. */
class CumpleanosController extends Controller
{
    public function index(Request $r, Cumpleanos $cumple)
    {
        $u = $r->user();
        $hoy = Cumpleanos::ahora()->startOfDay();
        $q = trim((string) $r->query('q'));
        $personas = $cumple->personas($u, $hoy);
        if ($q !== '') {
            $personas = $personas->filter(fn ($p) => str_contains(mb_strtolower($p->nombre.' '.$p->cliente->numero_documento), mb_strtolower($q)))->values();
        }
        $mes = (int) $r->query('mes');
        $mes = $mes >= 1 && $mes <= 12 ? $mes : null;
        $esAdmin = $u->esAdmin();

        return view('cumpleanos.index', [
            'hoy' => $hoy, 'q' => $q, 'mes' => $mes, 'esAdmin' => $esAdmin,
            'personas' => $personas,
            'deHoy' => $personas->where('dias', 0)->values(),
            'proximos' => $personas->whereBetween('dias', [1, 30])->values(),
            'porMes' => $personas->groupBy(fn ($p) => (int) $p->nacimiento->format('n'))->map(fn ($l) => $l->sortBy(fn ($p) => $p->nacimiento->format('d').$p->nombre)->values()),
            'conf' => Configuracion::actual(),
            'whatsapp' => $esAdmin ? Cumpleanos::estadoWhatsApp() : [false, ''],
            'enviadas' => $esAdmin ? CumpleFelicitacion::with(['cliente', 'usuario'])->latest('id')->limit(15)->get() : collect(),
            'sinFecha' => Cliente::personas()->visiblesPara($u)->where('activo', true)->whereNull('fecha_nacimiento')->count(),
        ]);
    }

    /** Solo el administrador: felicitación automática y texto del SMS. */
    public function guardar(Request $r)
    {
        abort_unless($r->user()->esAdmin(), 403);
        $d = $r->validate(['cumple_hora' => 'required|date_format:H:i', 'cumple_mensaje' => 'nullable|string|max:700']);
        Configuracion::actual()->update([
            'cumple_activo' => $r->boolean('cumple_activo'), 'cumple_hora' => $d['cumple_hora'],
            'cumple_mensaje' => trim((string) ($d['cumple_mensaje'] ?? '')) ?: null,
        ]);

        return back()->with('mensaje', 'Configuración de cumpleaños guardada.');
    }

    /** Solo el administrador (la cuenta de WhatsApp es la de MiCV), y solo el día del cumpleaños. */
    public function felicitar(Request $r, Cliente $cliente, Cumpleanos $cumple)
    {
        abort_if($cliente->esEmpresa(), 404, 'Las empresas son clientes de facturación de su negocio; no tienen CV en MiCV.');
        $u = $r->user();
        abort_unless($u->esAdmin() && $cliente->esVisiblePara($u), 403);
        abort_unless($cliente->fecha_nacimiento && Cumpleanos::cumpleEl($cliente->fecha_nacimiento, Cumpleanos::ahora()), 422, 'Hoy no es su cumpleaños.');
        [$ok, $detalle] = $cumple->felicitar($cliente, $u);

        return $ok ? back()->with('mensaje', $cliente->nombreCorto().': '.$detalle) : back()->withErrors(['whatsapp' => $cliente->nombreCorto().': '.$detalle]);
    }
}
