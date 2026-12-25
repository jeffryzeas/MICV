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
        $r->validate(['q' => 'nullable|string|max:100', 'estado' => ['nullable', Rule::in(array_keys(Iglesia::ESTADOS))], 'campo' => 'nullable|integer', 'sexo' => 'nullable|in:M,F', 'bautizado' => 'nullable|in:si,no', 'espiritu' => 'nullable|in:si,no', 'civil' => 'nullable|string|max:40', 'edad' => 'nullable|in:joven,adulto,mayor', 'cargo' => 'nullable|string|max:80', 'orden' => 'nullable|in:nombre,reciente,edad']);
        $edad = ['joven' => [0, 29], 'adulto' => [30, 59], 'mayor' => [60, 130]][$r->query('edad')] ?? null;

        return Miembro::with(['campo', 'cargos'])->buscar($r->query('q'))->delCampo($r->query('campo'))
            ->when($r->query('estado'), fn ($q, $v) => $q->where('estado', $v))->when($r->query('sexo'), fn ($q, $v) => $q->where('sexo', $v))
            ->when($r->query('bautizado'), fn ($q, $v) => $v === 'si' ? $q->whereNotNull('bautizado_en') : $q->whereNull('bautizado_en'))
            ->when($r->query('espiritu'), fn ($q, $v) => $q->where('espiritu_santo', $v === 'si'))
            ->when($r->query('civil'), fn ($q, $v) => $q->where('estado_civil', 'like', mb_substr($v, 0, 5).'%'))
            ->when($edad, fn ($q) => $q->whereDate('fecha_nacimiento', '<=', now()->subYears($edad[0])->toDateString())->whereDate('fecha_nacimiento', '>', now()->subYears($edad[1] + 1)->toDateString()))
            ->when($r->query('cargo'), fn ($q, $v) => $q->whereHas('cargos', fn ($c) => $c->vigentes()->where('cargo', $v)))
            ->when($r->query('orden') === 'reciente', fn ($q) => $q->orderByDesc('id'))->when($r->query('orden') === 'edad', fn ($q) => $q->orderByRaw('fecha_nacimiento IS NULL')->orderBy('fecha_nacimiento'))
            ->orderBy('primer_nombre')->orderBy('primer_apellido');
    }

    public function index(Request $r)
    {
        return view('iglesia.miembros.index', ['porIglesia' => Miembro::whereNotIn('estado', ['fallecido', 'trasladado'])->selectRaw('COALESCE(campo_id, 0) c, COUNT(*) n')->groupBy('c')->toBase()->pluck('n', 'c'),
            'cargos' => \App\Models\Iglesia\Cargo::vigentes()->distinct()->orderBy('cargo')->pluck('cargo'), 'miembros' => $this->filtrada($r)->paginate(24)->withQueryString(),
            'cuenta' => Miembro::delCampo($r->query('campo'))->selectRaw('estado, COUNT(*) n')->groupBy('estado')->pluck('n', 'estado')]);
    }

    public function exportar(Request $r)
    {
        $ms = $this->filtrada($r)->get();
        $filtro = implode(' · ', array_filter([Iglesia::ESTADOS[$r->query('estado')] ?? null, $r->query('campo') === '0' ? Iglesia::perfil()->nombreIglesia() : Iglesia::campos()->firstWhere('id', (int) $r->query('campo'))?->nombre,
            ['si' => 'bautizados', 'no' => 'sin bautizar'][$r->query('bautizado')] ?? null, ['si' => 'con el bautismo del Espíritu Santo', 'no' => 'sin el bautismo del Espíritu Santo'][$r->query('espiritu')] ?? null, $r->query('q') ? '«'.$r->query('q').'»' : null]));
        Actividad::registrar('iglesia_exportar', $ms->count().' miembros');
        if ($r->query('formato') === 'excel') {
            $c = fn ($n, $a, $t = 'texto') => ['nombre' => $n, 'ancho' => $a, 'tipo' => $t];
            $f = fn ($x) => $x?->toDateString();

            return Hoja::excel('Lista de miembros', $filtro ?: null, [['nombre' => 'Miembros', 'columnas' => [$c('Código', 11), $c('Nombre', 34), $c('Documento', 22), $c('Nacimiento', 13, 'fecha'), $c('Lugar de nacimiento', 24), $c('Edad', 8, 'entero'), $c('Sexo', 11), $c('Estado civil', 14), $c('Teléfono', 16), $c('Dirección', 36), $c('Estado', 13), $c('Iglesia', 26), $c('Cargos', 26), $c('Aceptó a Cristo', 14, 'fecha'), $c('Ingreso', 13, 'fecha'), $c('Bautismo', 13, 'fecha'), $c('Espíritu Santo', 14), $c('Procedencia', 24)],
                'filas' => $ms->map(fn ($m) => [$m->codigo, $m->nombreCompleto(), $m->documentoFormateado(), $f($m->fecha_nacimiento), $m->lugar_nacimiento, $m->edad(), $m->g('Masculino', 'Femenino'), $m->estado_civil, $m->telefono, implode(', ', array_filter([$m->direccion, $m->municipio, $m->departamento])), $m->estadoLegible(), Iglesia::nombreDe($m), $m->cargosVigentes(),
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

    /** ¿Cómo se registra? Cada opción abre el formulario ya preparado. */
    public const COMO = [
        'activo' => ['Miembro activo', 'user-check', 'Bautizado en agua y en comunión.'],
        'catecumeno' => ['Catecúmeno', 'book-open', 'Aceptó a Cristo y se prepara para el bautismo.'],
        'pasivo' => ['Miembro pasivo', 'moon', 'Es evangélico, pero no está casado o no está bautizado.'],
        'amigo' => ['Amigo', 'hand-heart', 'No reconciliado todavía. Ej: la esposa de un miembro.'],
        'pastor' => ['Pastor de la iglesia', 'church', 'Su nombre sale en certificados, cartas y recibos.'],
    ];

    public function elegir()
    {
        return view('iglesia.miembros.elegir', ['como' => self::permitidos()]);
    }

    /** El pastor lo registra solo quien administra los datos de la iglesia. */
    private static function permitidos(): array
    {
        return Iglesia::esJefe() && Iglesia::puede('igl_perfil') ? self::COMO : array_diff_key(self::COMO, ['pastor' => 1]);
    }

    public function create(Request $r)
    {
        $como = (string) $r->query('como');
        $nino = $r->filled('nino') && Iglesia::puede('igl_ninos') ? Nino::findOrFail($r->integer('nino')) : null;
        if (!$nino && !isset(self::permitidos()[$como])) {
            return redirect()->route('iglesia.miembros.elegir');
        }
        $m = new Miembro(['pais' => 'NI', 'estado' => $como === 'pastor' ? 'activo' : ($como ?: 'catecumeno'), 'telefono_codigo' => '+505', 'fecha_ingreso' => $como === 'amigo' ? null : now(), 'campo_id' => $r->integer('campo') ?: null]);
        // Desde la ficha de su pareja: ya se sabe quién es, a qué iglesia va y que están casados.
        if ($r->filled('conyuge') && ($con = Miembro::find($r->integer('conyuge')))) {
            $n = preg_split('/\s+/', trim((string) $con->conyuge)) ?: [];
            $m->fill(['conyuge_id' => $con->id, 'conyuge' => $con->nombreCompleto(), 'estado_civil' => preg_match('/^uni/iu', (string) $con->estado_civil) ? 'Unión libre' : 'Casado(a)', 'sexo' => ['M' => 'F', 'F' => 'M'][$con->sexo] ?? null, 'campo_id' => $con->campo_id, 'direccion' => $con->direccion, 'municipio' => $con->municipio, 'departamento' => $con->departamento,
                'primer_nombre' => $n[0] ?? null, 'segundo_nombre' => count($n) > 3 ? $n[1] : null, 'primer_apellido' => $n[count($n) > 3 ? 2 : 1] ?? null, 'segundo_apellido' => $n[count($n) > 3 ? 3 : 2] ?? null]);
            $m->setRelation('conyugeMiembro', $con);
        }
        if ($nino) {
            abort_if($nino->miembro_id, 422, 'Este niño ya pasó a membresía.');
            [$n, $a] = [explode(' ', $nino->nombres, 2), explode(' ', $nino->apellidos, 2)];
            $m->fill(['primer_nombre' => $n[0], 'segundo_nombre' => $n[1] ?? null, 'primer_apellido' => $a[0], 'segundo_apellido' => $a[1] ?? null, 'sexo' => $nino->sexo, 'fecha_nacimiento' => $nino->fecha_nacimiento, 'lugar_nacimiento' => $nino->lugar_nacimiento,
                'telefono' => $nino->telefono, 'direccion' => $nino->direccion, 'campo_id' => $nino->campo_id, 'fecha_conversion' => $nino->acepto_en, 'estado' => 'catecumeno', 'estado_civil' => 'Soltero(a)',
                'tipo_documento' => $nino->codigo_nacimiento ? 'partida_nacimiento' : null, 'numero_documento' => $nino->codigo_nacimiento]);
        }

        return view('iglesia.miembros.form', ['m' => $m, 'nino' => $nino, 'como' => $nino ? 'catecumeno' : $como]);
    }

    public function store(Request $r, Miembros $s)
    {
        $nino = $r->filled('nino_id') && Iglesia::puede('igl_ninos') ? Nino::whereNull('miembro_id')->findOrFail($r->integer('nino_id')) : null;
        $pastor = $r->boolean('pastor');
        abort_if($pastor && !isset(self::permitidos()['pastor']), 403);
        if ($pastor) {
            $r->merge(['campo_id' => null, 'estado' => 'activo']);
        }
        $m = DB::transaction(function () use ($s, $r, $nino, $pastor) {
            $m = $s->guardar($r, null, $nino);
            $pastor && $s->nombrarPastor($m);

            return $m;
        });
        Actividad::registrar('iglesia_miembro', $m->codigo.' '.$m->nombreCompleto());

        return redirect()->route('iglesia.miembros.show', $m)->with('mensaje', $m->nombreCompleto().' quedó '.$m->g('registrado', 'registrada').' con el código '.$m->codigo.($pastor ? ' como '.mb_strtolower($m->g('Pastor', 'Pastora')).' de la iglesia.' : '.'));
    }

    /** Un miembro que ya está registrado pasa a ser el pastor. */
    public function pastor(Miembro $miembro, Miembros $s)
    {
        abort_unless(isset(self::permitidos()['pastor']), 403);
        abort_if($miembro->campo_id, 422, 'Esta persona es de un campo. Páselo primero a la iglesia madre.');
        DB::transaction(fn () => $s->nombrarPastor($miembro));

        return back()->with('mensaje', $miembro->nombreCompleto().' es ahora '.mb_strtolower($miembro->g('Pastor', 'Pastora')).' de la iglesia. Su nombre saldrá en los documentos.');
    }

    /** Foto desde la ficha: se toca, se elige y queda. */
    public function guardarFoto(Request $r, Miembro $miembro)
    {
        $r->validate(['foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:51200']]);
        $vieja = $miembro->foto;
        $miembro->update(['foto' => Archivos::guardarImagen($r->file('foto'), 'iglesia/miembros', 900)]);
        Archivos::borrar($vieja);

        return back()->with('mensaje', 'Foto guardada.');
    }

    /** Documento en vivo: las reglas de Mi CV y, además, si ya está registrado en esta iglesia. */
    public function documento(Request $r)
    {
        $tipo = (string) $r->input('tipo_documento');
        $d = app(\App\Http\Controllers\DocumentoController::class)->consultar($r)->getData(true);
        if (!empty($d['vacio'])) {
            return response()->json($d);
        }
        $num = $d['numero_limpio'];
        // El código del certificado de nacimiento nicaragüense lleva dentro el municipio y la fecha, igual que la cédula.
        if ($tipo === 'partida_nacimiento' && ($d['cr']['valida'] ?? false) && preg_match('/^\d{13}[A-Z]$/', $num)) {
            $v = \App\Services\CedulaValidator::validar($num);
            if ($v['valida']) {
                $d['cr'] = array_merge($d['cr'], ['fecha_nacimiento' => $v['fecha_nacimiento'], 'municipio' => $v['municipio'], 'departamento' => $v['departamento']]);
            }
        }
        $m = !Iglesia::puede('igl_miembros') && !Iglesia::puede('igl_campos') ? null : Miembro::with('campo')->where('tipo_documento', $tipo)->where('numero_documento', $num)->whereKeyNot($r->integer('ignorar'))->first();
        $d['iglesia'] = $m ? ['nombre' => $m->nombreCompleto(), 'codigo' => $m->codigo, 'estado' => $m->estadoLegible(), 'en' => Iglesia::nombreDe($m), 'url' => Iglesia::puede('igl_miembros') ? route('iglesia.miembros.show', $m) : null] : null;

        return response()->json($d);
    }

    public function show(Miembro $miembro)
    {
        $miembro->load(['campo', 'cargos.campo', 'directivas', 'historial.autor', 'documentos', 'conyugeMiembro']);
        $anio = Iglesia::puede('igl_finanzas') ? Movimiento::vigentes()->where('miembro_id', $miembro->id)->where('salida', false)->whereYear('fecha', now()->year)->selectRaw('tipo, moneda, SUM(monto) t')->groupBy('tipo', 'moneda')->get() : null;

        return view('iglesia.miembros.show', ['m' => $miembro, 'aportes' => $anio, 'domingos' => \App\Services\Iglesia\Domingo::de($miembro), 'hijos' => $miembro->hijos()->get(), 'p' => Iglesia::perfil(),
            'servicio' => \App\Models\Iglesia\RolTarea::with('rol')->whereHas('rol')->where('miembro_id', $miembro->id)->orderByDesc('id')->limit(6)->get()]);
    }

    public function edit(Miembro $miembro)
    {
        return view('iglesia.miembros.form', ['m' => $miembro, 'nino' => null, 'como' => $miembro->estado]);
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

    /** Quiénes se reconciliaron, se descarriaron, se bautizaron… en un período. */
    public function movimientos(Request $r)
    {
        [$desde, $hasta] = InicioController::rango($r);
        $r->validate(['tipo' => ['nullable', Rule::in(array_keys(Iglesia::HECHOS))], 'campo' => 'nullable|integer']);
        $tipo = $r->query('tipo', 'reconciliacion');
        $base = fn () => \App\Models\Iglesia\Historial::whereHas('miembro', fn ($q) => $q->delCampo($r->query('campo')))->entre($desde->toDateString(), $hasta->toDateString());
        $lista = $base()->with('miembro.campo')->where('tipo', $tipo)->orderByDesc('fecha')->orderByDesc('id')->get();
        $datos = ['tipo' => $tipo, 'lista' => $lista, 'periodo' => 'Del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y')];

        return $r->query('formato') === 'pdf' ? Hoja::informe('iglesia.pdf.movimientos', $datos, 'movimientos.pdf', 'Movimiento de miembros')
            : view('iglesia.miembros.movimientos', $datos + ['cuenta' => $base()->selectRaw('tipo, COUNT(*) n')->groupBy('tipo')->pluck('n', 'tipo'), 'desde' => $desde, 'hasta' => $hasta]);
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
