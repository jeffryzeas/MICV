<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Movimiento;
use App\Models\Iglesia\Nino;
use App\Services\Iglesia\Hoja;
use App\Services\Iglesia\Miembros;
use App\Support\Archivos;
use App\Support\Iglesia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MiembroController extends Controller
{
    private function filtrada(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:100', 'estado' => ['nullable', Rule::in(array_keys(Iglesia::ESTADOS))], 'campo' => 'nullable|integer', 'sexo' => 'nullable|in:M,F', 'bautizado' => 'nullable|in:si,no', 'espiritu' => 'nullable|in:si,no']);

        return Miembro::with(['campo', 'cargos'])->buscar($r->query('q'))->delCampo($r->query('campo'))
            ->when($r->query('estado'), fn ($q, $v) => $q->where('estado', $v))->when($r->query('sexo'), fn ($q, $v) => $q->where('sexo', $v))
            ->when($r->query('bautizado'), fn ($q, $v) => $v === 'si' ? $q->whereNotNull('bautizado_en') : $q->whereNull('bautizado_en'))
            ->when($r->query('espiritu'), fn ($q, $v) => $q->where('espiritu_santo', $v === 'si'))
            ->orderBy('primer_nombre')->orderBy('primer_apellido');
    }

    public function index(Request $r)
    {
        return view('iglesia.miembros.index', ['miembros' => $this->filtrada($r)->paginate(24)->withQueryString(),
            'cuenta' => Miembro::delCampo($r->query('campo'))->selectRaw('estado, COUNT(*) n')->groupBy('estado')->pluck('n', 'estado')]);
    }

    public function exportar(Request $r)
    {
        $ms = $this->filtrada($r)->get();
        $filtro = implode(' · ', array_filter([Iglesia::ESTADOS[$r->query('estado')] ?? null, $r->query('campo') === '0' ? 'Iglesia madre' : Iglesia::campos()->firstWhere('id', (int) $r->query('campo'))?->nombre,
            ['si' => 'bautizados', 'no' => 'sin bautizar'][$r->query('bautizado')] ?? null, ['si' => 'con el bautismo del Espíritu Santo', 'no' => 'sin el bautismo del Espíritu Santo'][$r->query('espiritu')] ?? null, $r->query('q') ? '«'.$r->query('q').'»' : null]));
        Actividad::registrar('iglesia_exportar', $ms->count().' miembros');
        if ($r->query('formato') === 'excel') {
            $c = fn ($n, $a, $t = 'texto') => ['nombre' => $n, 'ancho' => $a, 'tipo' => $t];
            $f = fn ($x) => $x?->toDateString();

            return Hoja::excel('Lista de miembros', $filtro ?: null, [['nombre' => 'Miembros', 'columnas' => [$c('Código', 11), $c('Nombre', 34), $c('Documento', 22), $c('Nacimiento', 13, 'fecha'), $c('Edad', 8, 'entero'), $c('Sexo', 11), $c('Estado civil', 14), $c('Teléfono', 16), $c('Dirección', 36), $c('Estado', 13), $c('Campo', 22), $c('Cargos', 26), $c('Aceptó a Cristo', 14, 'fecha'), $c('Ingreso', 13, 'fecha'), $c('Bautismo', 13, 'fecha'), $c('Espíritu Santo', 14), $c('Procedencia', 24)],
                'filas' => $ms->map(fn ($m) => [$m->codigo, $m->nombreCompleto(), $m->documentoFormateado(), $f($m->fecha_nacimiento), $m->edad(), $m->g('Masculino', 'Femenino'), $m->estado_civil, $m->telefono, implode(', ', array_filter([$m->direccion, $m->municipio, $m->departamento])), $m->estadoLegible(), $m->campo?->nombre ?? 'Iglesia madre', $m->cargosVigentes(),
                    $f($m->fecha_conversion), $f($m->fecha_ingreso), $f($m->bautizado_en), $m->espiritu_santo ? 'Sí' : 'No', $m->procedencia])->all()]], 'miembros.xlsx');
        }

        return Hoja::informe('iglesia.pdf.miembros', ['miembros' => $ms, 'titulo' => 'Lista de miembros', 'filtro' => $filtro], 'miembros.pdf', 'Membresía', true);
    }

    /** Buscador de personas para los demás formularios. */
    public function buscar(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:100']);

        return response()->json(Miembro::with('campo')->buscar($r->query('q'))->whereNotIn('estado', ['fallecido'])->orderBy('primer_nombre')->limit(12)->get()
            ->map(fn ($m) => ['id' => $m->id, 'nombre' => $m->nombreCompleto(), 'nota' => implode(' · ', array_filter([$m->codigo, $m->estadoLegible(), $m->campo?->nombre])), 'documento' => $m->documentoFormateado(), 'sexo' => $m->sexo]));
    }

    public function create(Request $r)
    {
        $nino = $r->filled('nino') && Iglesia::puede('igl_ninos') ? Nino::findOrFail($r->integer('nino')) : null;
        $m = new Miembro(['pais' => 'NI', 'estado' => 'activo', 'telefono_codigo' => '+505', 'fecha_ingreso' => now()]);
        if ($nino) {
            abort_if($nino->miembro_id, 422, 'Este niño ya pasó a membresía.');
            [$n, $a] = [explode(' ', $nino->nombres, 2), explode(' ', $nino->apellidos, 2)];
            $m->fill(['primer_nombre' => $n[0], 'segundo_nombre' => $n[1] ?? null, 'primer_apellido' => $a[0], 'segundo_apellido' => $a[1] ?? null, 'sexo' => $nino->sexo, 'fecha_nacimiento' => $nino->fecha_nacimiento,
                'telefono' => $nino->telefono, 'direccion' => $nino->direccion, 'campo_id' => $nino->campo_id, 'fecha_conversion' => $nino->acepto_en, 'estado' => 'catecumeno',
                'tipo_documento' => $nino->codigo_nacimiento ? 'partida_nacimiento' : null, 'numero_documento' => $nino->codigo_nacimiento]);
        }

        return view('iglesia.miembros.form', ['m' => $m, 'nino' => $nino]);
    }

    public function store(Request $r, Miembros $s)
    {
        $nino = $r->filled('nino_id') && Iglesia::puede('igl_ninos') ? Nino::whereNull('miembro_id')->findOrFail($r->integer('nino_id')) : null;
        $m = $s->guardar($r, null, $nino);
        Actividad::registrar('iglesia_miembro', $m->codigo.' '.$m->nombreCompleto());

        return redirect()->route('iglesia.miembros.show', $m)->with('mensaje', $m->nombreCompleto().' quedó registrado.'.($m->cliente_id ? ' También está en Mi CV.' : ''));
    }

    public function show(Miembro $miembro)
    {
        $miembro->load(['campo', 'cargos.campo', 'directivas', 'historial.autor', 'documentos', 'conyugeMiembro']);
        $anio = Iglesia::puede('igl_finanzas') ? Movimiento::vigentes()->where('miembro_id', $miembro->id)->where('salida', false)->whereYear('fecha', now()->year)->selectRaw('tipo, moneda, SUM(monto) t')->groupBy('tipo', 'moneda')->get() : null;

        return view('iglesia.miembros.show', ['m' => $miembro, 'aportes' => $anio, 'impide' => Miembros::impedimentoCv($miembro)]);
    }

    public function edit(Miembro $miembro)
    {
        return view('iglesia.miembros.form', ['m' => $miembro, 'nino' => null]);
    }

    public function update(Request $r, Miembro $miembro, Miembros $s)
    {
        $s->guardar($r, $miembro);

        return redirect()->route('iglesia.miembros.show', $miembro)->with('mensaje', 'Ficha actualizada.');
    }

    public function destroy(Miembro $miembro)
    {
        abort_unless(Iglesia::esJefe(), 403, 'Solo el encargado de la iglesia puede borrar una ficha.');
        $miembro->delete();
        Actividad::registrar('iglesia_miembro_borrar', $miembro->codigo.' '.$miembro->nombreCompleto());

        return redirect()->route('iglesia.miembros.index')->with('mensaje', 'Ficha borrada. Sus recibos y certificados se conservan.');
    }

    /** Descarrío, reconciliación, traslado, nota pastoral… */
    public function hecho(Request $r, Miembro $miembro)
    {
        $d = $r->validate(['tipo' => ['required', Rule::in(array_diff(array_keys(Iglesia::HECHOS), ['campo', 'cargo', 'matrimonio']))], 'fecha' => 'required|date|before_or_equal:today|after:1900-01-01', 'detalle' => 'nullable|string|max:2000']);
        DB::transaction(function () use ($miembro, $d, $r) {
            $miembro->anotar($d['tipo'], $d['fecha'], $d['detalle'] ?? null, $r->user());
            $extra = match ($d['tipo']) {
                'espiritu_santo' => ['espiritu_santo' => true, 'espiritu_santo_en' => $d['fecha']],
                'bautismo' => ['bautizado_en' => $d['fecha']],
                'conversion' => $miembro->fecha_conversion ? [] : ['fecha_conversion' => $d['fecha']],
                default => [],
            };
            $extra && $miembro->update($extra);
        });
        Actividad::registrar('iglesia_historial', $miembro->codigo.' · '.Iglesia::HECHOS[$d['tipo']][0]);

        return back()->with('mensaje', Iglesia::HECHOS[$d['tipo']][0].': quedó en el historial. Estado: '.mb_strtolower($miembro->refresh()->estadoLegible()).'.');
    }

    public function borrarHecho(Miembro $miembro, int $hecho)
    {
        abort_unless(Iglesia::esJefe(), 403);
        $h = $miembro->historial()->findOrFail($hecho);
        // Si era el último cambio de estado, el miembro vuelve al estado que tenía antes.
        $ultimo = $miembro->historial()->whereColumn('estado_antes', '!=', 'estado_despues')->reorder('id', 'desc')->first();
        if ($ultimo && $ultimo->id === $h->id && $h->estado_antes) {
            $miembro->update(['estado' => $h->estado_antes]);
        }
        $h->delete();

        return back()->with('mensaje', 'Se quitó del historial.');
    }

    public function micv(Request $r, Miembro $miembro, Miembros $s)
    {
        if ($motivo = Miembros::impedimentoCv($miembro)) {
            return back()->withErrors(['general' => 'No se puede pasar a Mi CV: '.mb_strtolower($motivo)]);
        }
        $c = DB::transaction(fn () => $s->pasarAMiCv($miembro, $r->user()));

        return $c ? back()->with('mensaje', 'Ya está en Mi CV: ahora se le puede hacer su currículum.') : back()->withErrors(['general' => 'No se pudo pasar a Mi CV. Consulte al administrador.']);
    }

    public function foto(Miembro $miembro)
    {
        abort_unless($ruta = $miembro->rutaFoto(), 404);

        return Storage::disk(Archivos::DISCO)->response($ruta, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function ficha(Request $r, Miembro $miembro)
    {
        $miembro->load(['campo', 'cargos.campo', 'directivas']);

        return Hoja::informe('iglesia.pdf.ficha', ['m' => $miembro, 'foto' => Archivos::dataUri($miembro->foto), 'historial' => $r->boolean('historial', true) ? $miembro->historial : null], 'ficha-'.$miembro->codigo.'.pdf', 'Ficha '.$miembro->codigo);
    }
}
