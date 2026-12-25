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
    private function filtrada(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:100', 'clase' => 'nullable|integer', 'campo' => 'nullable|integer', 'ver' => 'nullable|in:activos,inactivos', 'sexo' => 'nullable|in:M,F', 'edad' => 'nullable|in:0-3,4-6,7-9,10-12,13-17', 'presentado' => 'nullable|in:si,no']);
        $e = $r->filled('edad') ? array_map('intval', explode('-', $r->query('edad'))) : null;

        return Nino::with(['clase', 'campo'])->buscar($r->query('q'))->delCampo($r->query('campo'))->where('activo', $r->query('ver') !== 'inactivos')->when($r->filled('clase'), fn ($q) => $r->integer('clase') ? $q->where('clase_id', $r->integer('clase')) : $q->whereNull('clase_id'))
            ->when($r->query('sexo'), fn ($q, $v) => $q->where('sexo', $v))->when($r->query('presentado'), fn ($q, $v) => $v === 'si' ? $q->whereNotNull('presentado_en') : $q->whereNull('presentado_en'))
            ->when($e, fn ($q) => $q->whereDate('fecha_nacimiento', '<=', now()->subYears($e[0])->toDateString())->whereDate('fecha_nacimiento', '>', now()->subYears($e[1] + 1)->toDateString()))->orderBy('nombres')->orderBy('apellidos');
    }

    public function index(Request $r)
    {
        return view('iglesia.ninos.index', ['ninos' => $this->filtrada($r)->paginate(24)->withQueryString(), 'clases' => Clase::where('activa', true)->delCampo($r->query('campo'))->withCount(['ninos' => fn ($q) => $q->where('activo', true)])->orderBy('edad_desde')->get(), 'total' => Nino::where('activo', true)->delCampo($r->query('campo'))->count()]);
    }

    /** Lista de niños para imprimir o usar en Excel. */
    public function exportar(Request $r)
    {
        $ns = $this->filtrada($r)->get();
        $clase = $r->integer('clase') ? Clase::find($r->integer('clase')) : null;
        Actividad::registrar('iglesia_exportar', $ns->count().' niños');
        if ($r->query('formato') === 'excel') {
            $c = fn ($n, $a, $t = 'texto') => ['nombre' => $n, 'ancho' => $a, 'tipo' => $t];

            return Hoja::excel('Lista de niños', $clase?->nombre, [['nombre' => 'Niños', 'columnas' => [$c('Código', 11), $c('Nombre', 34), $c('Nacimiento', 13, 'fecha'), $c('Edad', 8, 'entero'), $c('Sexo', 8), $c('Clase', 20), $c('Iglesia', 26), $c('Madre', 28), $c('Padre', 28), $c('Responsable', 28), $c('Teléfono', 16), $c('Dirección', 34), $c('Presentado', 13, 'fecha')],
                'filas' => $ns->map(fn ($n) => [$n->codigo, $n->nombreCompleto(), $n->fecha_nacimiento?->toDateString(), $n->edad(), $n->sexo === 'F' ? 'Niña' : 'Niño', $n->clase?->nombre, Iglesia::nombreDe($n), $n->madre, $n->padre, $n->responsable, $n->telefono, $n->direccion, $n->presentado_en?->toDateString()])->all()]], 'ninos.xlsx');
        }

        return Hoja::informe('iglesia.pdf.ninos', ['ninos' => $ns, 'clase' => $clase], 'ninos.pdf', 'Niños', true);
    }

    /** Buscador de niños para la presentación. */
    public function buscar(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:100']);

        return response()->json(Nino::with(['campo', 'clase'])->buscar($r->query('q'))->where('activo', true)->orderBy('nombres')->limit(12)->get()->map(fn ($n) => ['id' => $n->id, 'nombre' => $n->nombreCompleto(), 'nota' => implode(' · ', array_filter([$n->codigo, $n->edad() !== null ? $n->edad().' años' : null, Iglesia::nombreDe($n)])),
            'llenar' => ['documento' => $n->codigo_nacimiento, 'nacimiento' => $n->fecha_nacimiento?->toDateString(), 'padre' => $n->padre, 'madre' => $n->madre]]));
    }

    public function clases(Request $r)
    {
        return view('iglesia.clases.index', ['clases' => Clase::with(['maestro', 'maestroUsuario', 'campo'])->withCount(['ninos' => fn ($q) => $q->where('activo', true)])->delCampo($r->query('campo'))->orderByDesc('activa')->orderBy('edad_desde')->get(), 'sinClase' => Iglesia::soloSusClases() ? 0 : Nino::where('activo', true)->whereNull('clase_id')->count()]);
    }

    public function formClase(?Clase $clase = null)
    {
        abort_if(Iglesia::soloSusClases(), 403, 'Las clases las crea quien dirige la escuela dominical.');

        return view('iglesia.clases.form', ['c' => $clase?->exists ? $clase : new Clase, 'usuarios' => $this->usuarios()]);
    }

    private function usuarios()
    {
        return Iglesia::soloSusClases() ? collect() : User::where('cyber_id', Iglesia::negocioId())->where('rol', 'cyber')->where('activo', true)->when(Iglesia::campoFijo(), fn ($q, $c) => $q->where('iglesia_campo_id', $c))->orderBy('name')->get(['id', 'name']);
    }

    public function create(Request $r)
    {
        return view('iglesia.ninos.form', ['n' => tap(new Nino(['activo' => true, 'clase_id' => $r->integer('clase') ?: null]), fn ($n) => $this->familia($n, $r)), 'clases' => Clase::where('activa', true)->orderBy('edad_desde')->get()]);
    }

    /** Desde la ficha de la mamá o el papá: la familia ya se conoce. */
    private function familia(Nino $n, Request $r): void
    {
        $m = $r->filled('de') && Iglesia::puede('igl_miembros') ? \App\Models\Iglesia\Miembro::with('conyugeMiembro')->find($r->integer('de')) : null;
        if (!$m) {
            return;
        }
        [$suyo, $otro] = $m->sexo === 'F' ? ['madre', 'padre'] : ['padre', 'madre'];
        $n->fill([$suyo => $m->nombreCompleto(), $suyo.'_id' => $m->id, $otro => $m->conyuge, $otro.'_id' => $m->conyuge_id, 'responsable' => $m->nombreCompleto(), 'parentesco' => ucfirst($suyo), 'telefono' => $m->telefono, 'direccion' => $m->direccion, 'campo_id' => $m->campo_id,
            'apellidos' => trim(implode(' ', array_filter($m->sexo === 'F' ? [$m->conyugeMiembro?->primer_apellido, $m->primer_apellido] : [$m->primer_apellido, $m->conyugeMiembro?->primer_apellido])))]);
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
        // El responsable es la mamá o el papá, si no se escribió a otra persona.
        if (blank($r->input('responsable'))) {
            $r->merge(['responsable' => $r->input('madre') ?: $r->input('padre'), 'parentesco' => $r->input('parentesco') ?: ($r->input('madre') ? 'Madre' : 'Padre')]);
        }
        $r->merge(['codigo_nacimiento' => Documentos::limpiar('partida_nacimiento', $r->input('codigo_nacimiento')) ?: null]);
        $f = ['nullable', 'date', 'before_or_equal:today'];
        $d = $r->validate(['nombres' => 'required|string|max:120', 'apellidos' => 'required|string|max:120', 'sexo' => ['required', Rule::in(['M', 'F'])], 'fecha_nacimiento' => ['required', 'date', 'before_or_equal:today', 'after:'.now()->subYears(18)->toDateString()], 'codigo_nacimiento' => 'nullable|string|max:40', 'lugar_nacimiento' => 'nullable|string|max:150',
            'madre_id' => ['nullable', 'integer', Rule::exists('igl_miembros', 'id')->where('cyber_id', $neg)], 'padre_id' => ['nullable', 'integer', Rule::exists('igl_miembros', 'id')->where('cyber_id', $neg)],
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
            $ced = preg_match('/^\d{13}[A-Z]$/', $d['codigo_nacimiento']) ? \App\Services\CedulaValidator::validar($d['codigo_nacimiento']) : null;
            if ($ced && $ced['valida']) {
                $d['lugar_nacimiento'] = ($d['lugar_nacimiento'] ?? null) ?: implode(', ', array_unique(array_filter([$ced['municipio'], $ced['departamento']])));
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
        return view('iglesia.ninos.show', ['n' => $nino->load(['clase.maestro', 'campo', 'seguimientos.autor', 'miembro', 'madreMiembro', 'padreMiembro']), 'domingos' => \App\Services\Iglesia\Domingo::de($nino), 'asis' => $this->resumen($nino), 'ultimas' => $nino->asistencias()->with('clase')->limit(12)->get()]);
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

    public function guardarFoto(Request $r, Nino $nino)
    {
        $r->validate(['foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:51200']]);
        $vieja = $nino->foto;
        $nino->update(['foto' => Archivos::guardarImagen($r->file('foto'), 'iglesia/ninos', 900)]);
        Archivos::borrar($vieja);

        return back()->with('mensaje', 'Foto guardada.');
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

        return redirect()->route('iglesia.clases.index')->with('mensaje', 'Clase guardada.');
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
