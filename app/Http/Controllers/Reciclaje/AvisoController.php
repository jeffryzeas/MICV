<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;
use App\Models\Reciclaje\Aviso;
use App\Models\Reciclaje\PerfilNegocio;
use App\Services\Reciclaje\Avisos;
use App\Services\Reciclaje\ResumenDia;
use App\Services\WhatsApp\Plantillas;
use App\Support\Reciclaje;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Reporte diario al jefe por WhatsApp (los módulos «Mensajes / SMS» y «Resumen del día» siguen igual). */
class AvisoController extends Controller
{
    private function fecha(Request $r): Carbon
    {
        $r->validate(['fecha' => 'nullable|date_format:Y-m-d|before_or_equal:today']);

        return $r->filled('fecha') ? Carbon::parse($r->fecha) : Avisos::ahora(Reciclaje::negocio())->startOfDay();
    }

    public function index(Request $r, ResumenDia $resumen, Avisos $avisos)
    {
        $fecha = $this->fecha($r);
        $perfil = PerfilNegocio::firstOrCreate([], PerfilNegocio::inicial());
        $datos = $resumen->datos($fecha);

        return view('reciclaje.avisos.index', [
            'perfil' => $perfil, 'fecha' => $fecha, 'datos' => $datos,
            'textos' => $avisos->textos($fecha, $perfil->aviso_incluir),
            'whatsapp' => Avisos::estadoWhatsApp('rec_resumen'),
            'avisos' => Aviso::with('usuario')->where('tipo', 'resumen')->latest('id')->limit(30)->get(),
            'ahora' => Avisos::ahora(Reciclaje::negocio()),
        ]);
    }

    public function guardar(Request $r)
    {
        $d = $r->validate([
            'aviso_hora' => 'required|date_format:H:i',
            'destinos' => 'nullable|array|max:5',
            'destinos.*.nombre' => 'nullable|string|max:80',
            'destinos.*.telefono' => 'nullable|string|max:30|regex:/^[+\d\s()-]{8,30}$/',
            'incluir' => 'nullable|array', 'incluir.*' => 'in:'.implode(',', array_keys(Avisos::INCLUIR)),
        ], ['destinos.*.telefono.regex' => 'Escriba el número con código de país, por ejemplo +506 8888 8888.']);
        $destinos = collect($d['destinos'] ?? [])->filter(fn ($x) => trim((string) ($x['telefono'] ?? '')) !== '')
            ->map(fn ($x) => ['nombre' => trim((string) ($x['nombre'] ?? '')), 'telefono' => trim((string) $x['telefono'])])->values()->all();
        if ($r->boolean('aviso_activo') && !$destinos) {
            return back()->withErrors(['destinos' => 'Para activar el envío diario agregue al menos un número.'])->withInput();
        }
        PerfilNegocio::firstOrCreate([], PerfilNegocio::inicial())->update([
            'aviso_activo' => $r->boolean('aviso_activo'), 'aviso_hora' => $d['aviso_hora'],
            'aviso_sin_movimiento' => $r->boolean('aviso_sin_movimiento'), 'aviso_destinos' => $destinos,
            'aviso_incluir' => array_values($d['incluir'] ?? []) ?: array_keys(Avisos::INCLUIR),
        ]);

        return back()->with('ok', $r->boolean('aviso_activo') ? 'Listo: el reporte sale todos los días a las '.$d['aviso_hora'].'.' : 'Configuración guardada (envío diario apagado).');
    }

    /** Mandar ahora (prueba o reenvío). */
    public function enviar(Request $r, Avisos $avisos)
    {
        $fecha = $this->fecha($r);
        try {
            $res = $avisos->enviarResumen(Reciclaje::negocio(), $fecha, $r->user());
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $ok = collect($res)->where('ok', true)->count();
        $msg = collect($res)->map(fn ($x) => $x['nombre'].': '.$x['detalle'])->implode(' · ');

        return back()->with($ok === count($res) ? 'ok' : 'error', $msg);
    }

    public function pdf(Request $r, ResumenDia $resumen)
    {
        $fecha = $this->fecha($r);

        return response($resumen->pdf($fecha), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Resumen-'.$fecha->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Solo el administrador del sistema: crea en Meta las plantillas de reciclaje que falten. */
    public function plantillas(Request $r, Plantillas $plantillas)
    {
        abort_unless($r->user()->esAdmin(), 403);
        $hechas = [];
        try {
            foreach (['rec_resumen', 'rec_cumple'] as $cual) {
                if (!\App\Models\WhatsApp\Plantilla::where('nombre', \App\Models\WhatsApp\Plantilla::SISTEMA[$cual])->whereNotIn('estado', ['REJECTED', 'DISABLED'])->exists()) {
                    $plantillas->crearDelSistema($cual);
                    $hechas[] = \App\Models\WhatsApp\Plantilla::SISTEMA[$cual];
                }
            }
        } catch (\Throwable $e) {
            return back()->with('error', 'Meta respondió: '.$e->getMessage());
        }

        return back()->with('ok', $hechas ? 'Plantillas enviadas a Meta: '.implode(', ', $hechas).'. Meta suele aprobarlas en minutos.' : 'Las plantillas ya existen.');
    }
}
