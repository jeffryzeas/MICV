<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Asistencia;
use App\Models\Iglesia\Clase;
use App\Models\Iglesia\Nino;
use App\Models\Iglesia\Seguimiento;
use App\Models\User;
use App\Services\Iglesia\Hoja;
use App\Support\Archivos;
use App\Support\Documentos;
use App\Support\Iglesia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Niños y sus maestros: clases, asistencia y seguimiento. Un maestro ve solo las clases que tiene asignadas. */
class NinoController extends Controller
{
    public function index(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:100', 'clase' => 'nullable|integer', 'campo' => 'nullable|integer', 'ver' => 'nullable|in:activos,inactivos']);
        $q = Nino::with(['clase', 'campo'])->delCampo($r->query('campo'))->where('activo', $r->query('ver') !== 'inactivos')->when($r->query('clase'), fn ($q, $v) => $q->where('clase_id', $v));
        foreach (array_filter(explode(' ', (string) $r->query('q'))) as $p) {
            $l = '%'.addcslashes($p, '%_\\').'%';
            $q->where(fn ($w) => $w->where('nombres', 'like', $l)->orWhere('apellidos', 'like', $l)->orWhere('madre', 'like', $l)->orWhere('padre', 'like', $l)->orWhere('responsable', 'like', $l));
        }

        return view('iglesia.ninos.index', ['ninos' => $q->orderBy('nombres')->paginate(24)->withQueryString(), 'clases' => Clase::with(['maestro', 'maestroUsuario', 'campo'])->withCount(['ninos' => fn ($q) => $q->where('activo', true)])->delCampo($r->query('campo'))->orderByDesc('activa')->orderBy('edad_desde')->get(), 'usuarios' => $this->usuarios()]);
    }

    private function usuarios()
    {
        return Iglesia::soloSusClases() ? collect() : User::where('cyber_id', Iglesia::negocioId())->where('rol', 'cyber')->where('activo', true)->when(Iglesia::campoFijo(), fn ($q, $c) => $q->where('iglesia_campo_id', $c))->orderBy('name')->get(['id', 'name']);
    }

    public function create(Request $r)
    {
        return view('iglesia.ninos.form', ['n' => new Nino(['activo' => true, 'clase_id' => $r->integer('clase') ?: null]), 'clases' => Clase::where('activa', true)->orderBy('edad_desde')->get()]);
    }

    public function edit(Nino $nino)
    {
        return view('iglesia.ninos.form', ['n' => $nino, 'clases' => Clase::orderBy('edad_desde')->get()]);
    }

    public function store(Request $r)
    {
        return $this->guardar($r, new Nino);
    }

    public function update(Request $r, Nino $nino)
    {
        return $this->guardar($r, $nino);
    }

    private function guardar(Request $r, Nino $n)
    {
        $neg = Iglesia::negocioId();
        $r->merge(['codigo_nacimiento' => Documentos::limpiar('partida_nacimiento', $r->input('codigo_nacimiento')) ?: null]);
        $f = ['nullable', 'date', 'before_or_equal:today'];
        $d = $r->validate(['nombres' => 'required|string|max:120', 'apellidos' => 'required|string|max:120', 'sexo' => ['required', Rule::in(['M', 'F'])], 'fecha_nacimiento' => ['required', 'date', 'before_or_equal:today', 'after:'.now()->subYears(18)->toDateString()], 'codigo_nacimiento' => 'nullable|string|max:40',
            'clase_id' => [Iglesia::soloSusClases() ? 'required' : 'nullable', 'integer'], 'campo_id' => ['nullable', 'integer', Rule::exists('igl_campos', 'id')->where('cyber_id', $neg)], 'padre' => 'nullable|string|max:150', 'madre' => 'nullable|string|max:150', 'responsable' => 'required|string|max:150', 'parentesco' => 'nullable|string|max:40',
            'telefono' => 'nullable|string|max:40', 'direccion' => 'nullable|string|max:255', 'salud' => 'nullable|string|max:1000', 'retiran' => 'nullable|string|max:255', 'presentado_en' => $f, 'acepto_en' => $f, 'notas' => 'nullable|string|max:2000', 'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:51200']],
            ['fecha_nacimiento.after' => 'Este módulo es para menores de 18 años. Regístrelo en Miembros.'], ['clase_id' => 'clase', 'fecha_nacimiento' => 'fecha de nacimiento']);
        unset($d['foto']);
        $clase = filled($d['clase_id'] ?? null) ? Clase::findOrFail($d['clase_id']) : null;
        $d['campo_id'] = $clase ? $clase->campo_id : ($d['campo_id'] ?? null);
        if ($d['codigo_nacimiento']) {
            // Las mismas reglas del código de persona que usa Mi CV.
            $v = Documentos::validar('partida_nacimiento', $d['codigo_nacimiento']);
            if (!$v['valida']) {
                throw ValidationException::withMessages(['codigo_nacimiento' => $v['errores'][0]]);
            }
            if (Nino::withoutGlobalScopes()->where('cyber_id', $neg)->where('codigo_hash', hash_hmac('sha256', $d['codigo_nacimiento'], (string) config('app.key')))->when($n->exists, fn ($q) => $q->whereKeyNot($n->id))->exists()) {
                throw ValidationException::withMessages(['codigo_nacimiento' => 'Ese código ya está registrado para otro niño de la iglesia.']);
            }
        }
        $vieja = null;
        if ($r->hasFile('foto') || $r->boolean('quitar_foto')) {
            $vieja = $n->foto;
            $d['foto'] = $r->hasFile('foto') ? Archivos::guardarImagen($r->file('foto'), 'iglesia/ninos', 900) : null;
        }
        $n->fill($d + ['activo' => $n->exists ? $r->boolean('activo') : true])->save();
        Archivos::borrar($vieja);
        Actividad::registrar('iglesia_nino', '#'.$n->id);

        return redirect()->route('iglesia.ninos.show', $n)->with('mensaje', 'Ficha de '.$n->nombres.' guardada.');
    }

    public function show(Nino $nino)
    {
        return view('iglesia.ninos.show', ['n' => $nino->load(['clase', 'campo', 'seguimientos.autor', 'miembro']), 'asis' => $this->resumen($nino), 'ultimas' => $nino->asistencias()->with('clase')->limit(12)->get()]);
    }

    private function resumen(Nino $n): array
    {
        $a = Asistencia::where('nino_id', $n->id)->get(['presente', 'biblia', 'versiculo']);

        return ['total' => $a->count(), 'si' => $a->where('presente', true)->count(), 'biblia' => $a->where('biblia', true)->count(), 'versiculo' => $a->where('versiculo', true)->count()];
    }

    public function destroy(Nino $nino)
    {
        abort_unless(Iglesia::esJefe(), 403, 'Solo el encargado de la iglesia puede borrar una ficha.');
        $foto = $nino->foto;
        $nino->delete();
        Archivos::borrar($foto);

        return redirect()->route('iglesia.ninos.index')->with('mensaje', 'Ficha borrada.');
    }

    public function foto(Nino $nino)
    {
        abort_unless(Archivos::existe($nino->foto), 404);

        return Storage::disk(Archivos::DISCO)->response($nino->foto, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    public function pdf(Nino $nino)
    {
        return Hoja::informe('iglesia.pdf.nino', ['n' => $nino->load(['clase', 'campo', 'seguimientos.autor']), 'foto' => Archivos::dataUri($nino->foto), 'asis' => $this->resumen($nino)], 'nino-'.$nino->id.'.pdf', 'Ficha de seguimiento');
    }

    public function seguimiento(Request $r, Nino $nino)
    {
        $d = $r->validate(['tipo' => ['required', Rule::in(array_keys(Seguimiento::TIPOS))], 'fecha' => 'required|date|before_or_equal:today', 'detalle' => 'required|string|max:2000']);
        Seguimiento::create($d + ['nino_id' => $nino->id, 'user_id' => $r->user()->id]);

        return back()->with('mensaje', 'Seguimiento anotado.');
    }

    // ── Clases y asistencia ──

    public function guardarClase(Request $r, ?Clase $clase = null)
    {
        abort_if(Iglesia::soloSusClases(), 403, 'Las clases las crea el encargado.');
        $neg = Iglesia::negocioId();
        $d = $r->validate(['nombre' => 'required|string|max:120', 'edad_desde' => 'nullable|integer|between:0,17', 'edad_hasta' => 'nullable|integer|between:0,17|gte:edad_desde', 'horario' => 'nullable|string|max:120', 'maestro_id' => ['nullable', 'integer', Rule::exists('igl_miembros', 'id')->where('cyber_id', $neg)],
            'maestro_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('cyber_id', $neg)], 'campo_id' => ['nullable', 'integer', Rule::exists('igl_campos', 'id')->where('cyber_id', $neg)]]);
        $clase?->exists ? $clase->update($d + ['activa' => $r->boolean('activa')]) : Clase::create($d + ['activa' => true]);

        return back()->with('mensaje', 'Clase guardada.');
    }

    public function asistencia(Request $r, Clase $clase)
    {
        $r->validate(['fecha' => 'nullable|date|before_or_equal:today']);
        $fecha = $r->query('fecha', now()->toDateString());

        return view('iglesia.ninos.asistencia', ['clase' => $clase, 'fecha' => $fecha, 'ninos' => $clase->ninos()->where('activo', true)->orderBy('nombres')->get(),
            'marcas' => Asistencia::where('clase_id', $clase->id)->whereDate('fecha', $fecha)->get()->keyBy('nino_id'),
            'previas' => Asistencia::where('clase_id', $clase->id)->selectRaw('fecha, SUM(CASE WHEN presente = 1 THEN 1 ELSE 0 END) si, COUNT(*) n')->groupBy('fecha')->orderByDesc('fecha')->limit(10)->get()]);
    }

    public function guardarAsistencia(Request $r, Clase $clase)
    {
        $d = $r->validate(['fecha' => 'required|date|before_or_equal:today', 'a' => 'nullable|array|max:300', 'a.*' => 'array', 'a.*.*' => Rule::in(['presente', 'biblia', 'versiculo'])]);
        $n = 0;
        DB::transaction(function () use ($clase, $d, $r, &$n) {
            foreach ($clase->ninos()->where('activo', true)->pluck('id') as $id) {
                $m = $d['a'][$id] ?? [];
                $si = (bool) $m; // si trajo Biblia o dijo el versículo, vino
                $n += $si;
                // whereDate: SQLite guarda la fecha con hora y updateOrCreate no la encontraría.
                $fila = Asistencia::where('nino_id', $id)->where('clase_id', $clase->id)->whereDate('fecha', $d['fecha'])->first() ?? new Asistencia(['nino_id' => $id, 'clase_id' => $clase->id, 'fecha' => $d['fecha']]);
                $fila->fill(['presente' => $si, 'biblia' => in_array('biblia', $m, true), 'versiculo' => in_array('versiculo', $m, true), 'user_id' => $r->user()->id])->save();
            }
        });

        return redirect()->route('iglesia.clases.asistencia', [$clase, 'fecha' => $d['fecha']])->with('mensaje', "Asistencia guardada: $n presentes.");
    }
}
