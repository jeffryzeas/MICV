<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Cyber;
use App\Models\Iglesia\Campo;
use App\Models\Iglesia\Ceremonia;
use App\Models\Iglesia\Documento;
use App\Models\Iglesia\Historial;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Movimiento;
use App\Models\Iglesia\Nino;
use App\Models\Iglesia\Perfil;
use App\Models\Iglesia\Recaudo;
use App\Models\Iglesia\Rol;
use App\Services\Cumpleanos;
use App\Services\Iglesia\Domingo;
use App\Services\Iglesia\Emisor;
use App\Services\Iglesia\Fondos;
use App\Services\Iglesia\Hoja;
use App\Support\Archivos;
use App\Support\Iglesia;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class InicioController extends Controller
{
    public function index()
    {
        if ($d = Iglesia::directivaFija()) { // el presidente empieza en su directiva
            return redirect()->route('iglesia.directivas.show', $d);
        }
        $ver = fn ($m) => Iglesia::puede($m);
        $estados = $ver('igl_miembros') ? Miembro::selectRaw('estado, COUNT(*) n')->groupBy('estado')->pluck('n', 'estado') : collect();
        $mes = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];
        $dom = Iglesia::domingo();
        $roles = $ver('igl_roles') ? Rol::with('tareas.miembro')->delCampo((string) (int) Iglesia::campoFijo())->whereDate('fecha', $dom->toDateString())->get()->keyBy('clase') : null;

        return view('iglesia.inicio', [
            'p' => Iglesia::perfil(), 'estados' => $estados, 'domingo' => $dom, 'roles' => $roles,
            'ninos' => $ver('igl_ninos') ? Nino::where('activo', true)->count() : null,
            'campos' => $ver('igl_campos') ? Campo::where('activo', true)->count() : null,
            'fondos' => $ver('igl_finanzas') ? Fondos::resumen() : null,
            'ingresos' => $ver('igl_finanzas') ? Movimiento::vigentes()->where('salida', false)->whereNotIn('tipo', Movimiento::SIN_TOTAL)->entre(...$mes)->selectRaw('moneda, SUM(monto) t')->groupBy('moneda')->pluck('t', 'moneda') : collect(),
            'cultos' => $ver('igl_asistencia') ? Domingo::cultos()->where('tipo', 'dominical')->when(!Iglesia::campoFijo(), fn ($q) => $q->whereNull('campo_id'))->limit(8)->get()->reverse()->values() : null,
            'ausentes' => $ver('igl_asistencia') ? Domingo::ausentes() : collect(),
            'recaudos' => $ver('igl_recaudos') ? Recaudo::whereNull('cerrado_en')->withSum('aportes as dado', 'monto')->orderByDesc('id')->limit(3)->get() : collect(),
            'cumple' => $ver('igl_cumpleanos') ? $this->personas()->filter(fn ($x) => $x->dias <= 7)->take(6) : collect(),
            'historial' => $ver('igl_miembros') ? Historial::with('miembro.campo')->whereHas('miembro')->orderByDesc('id')->limit(6)->get() : collect(),
            'ceremonias' => $ver('igl_ceremonias') ? Ceremonia::whereDate('fecha', '>=', now()->toDateString())->orderBy('fecha')->limit(5)->get() : collect(),
        ]);
    }

    /** El administrador del sistema elige con qué iglesia trabaja. */
    public function negocio(Cyber $cyber)
    {
        abort_unless(Iglesia::habilitados($cyber), 404);
        session(['iglesia_negocio' => $cyber->id]);

        return redirect()->route('iglesia.inicio');
    }

    private function personas()
    {
        $hoy = Cumpleanos::ahora()->startOfDay();

        return Miembro::with('campo')->whereNotNull('fecha_nacimiento')->whereNotIn('estado', ['fallecido', 'trasladado', 'amigo'])->get()->map(function ($m) use ($hoy) {
            $prox = Cumpleanos::proximo($m->fecha_nacimiento, $hoy);

            return (object) ['m' => $m, 'fecha' => $prox, 'dias' => (int) $hoy->diffInDays($prox, true), 'cumple' => $prox->year - $m->fecha_nacimiento->year,
                'texto' => '🎉 ¡Feliz cumpleaños, '.$m->primer_nombre."! 🎂\nLa iglesia ".Iglesia::perfil()->nombreIglesia().' le felicita en este día. Que el Señor le bendiga y le guarde. (Números 6:24)'];
        })->sortBy('dias')->values();
    }

    public function cumpleanos(Request $r)
    {
        $r->validate(['mes' => 'nullable|integer|between:1,12', 'campo' => 'nullable|integer']);
        $todas = $this->personas()->filter(fn ($x) => !$r->filled('campo') || (int) $x->m->campo_id === $r->integer('campo'));
        $mes = $r->integer('mes');
        $lista = $mes ? $todas->filter(fn ($x) => $x->m->fecha_nacimiento->month === $mes)->sortBy(fn ($x) => $x->m->fecha_nacimiento->day)->values() : $todas->filter(fn ($x) => $x->dias <= 45);
        if ($r->query('formato') === 'pdf') {
            $m = $mes ?: now()->month;

            return Hoja::informe('iglesia.pdf.cumpleanos', ['personas' => $todas->filter(fn ($x) => $x->m->fecha_nacimiento->month === $m)->sortBy(fn ($x) => $x->m->fecha_nacimiento->day), 'mes' => Carbon::create(2024, $m, 1)->locale('es')->translatedFormat('F')], "cumpleanos-$m.pdf", 'Cumpleaños');
        }

        return view('iglesia.cumpleanos', ['hoy' => $todas->filter(fn ($x) => $x->dias === 0), 'lista' => $lista, 'mes' => $mes, 'sinFecha' => Miembro::whereNull('fecha_nacimiento')->count()]);
    }

    public function perfil()
    {
        return view('iglesia.perfil', ['p' => Iglesia::perfil()->load('pastor')]);
    }

    public function guardarPerfil(Request $r)
    {
        $p = Iglesia::perfil();
        $d = $r->validate(['nombre' => 'required|string|max:150', 'denominacion' => 'nullable|string|max:150', 'lema' => 'nullable|string|max:200', 'personeria' => 'nullable|string|max:80', 'presbiterio' => 'nullable|string|max:150', 'direccion' => 'nullable|string|max:255',
            'municipio' => 'nullable|string|max:100', 'departamento' => 'nullable|string|max:100', 'telefono' => 'nullable|string|max:40', 'correo' => 'nullable|email|max:150', 'redes' => 'nullable|string|max:200', 'horarios' => 'nullable|string|max:255',
            'secretario_nombre' => 'nullable|string|max:150', 'moneda' => ['required', \Illuminate\Validation\Rule::in(array_unique(array_column(\App\Support\PosPaises::PAISES, 0)))],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:51200']]);
        $viejas = [];
        foreach (['logo'] as $c) {
            unset($d[$c]);
            if ($r->hasFile($c)) {
                $d[$c] = Archivos::guardarImagen($r->file($c), 'iglesia/perfil', 900, true);
                $viejas[] = $p->$c;
            } elseif ($r->boolean('quitar_'.$c)) {
                $d[$c] = null;
                $viejas[] = $p->$c;
            }
        }
        $p->update($d);
        array_map([Archivos::class, 'borrar'], array_filter($viejas));
        Actividad::registrar('iglesia_perfil', $p->nombreIglesia());

        return back()->with('mensaje', 'Datos de la iglesia guardados. Los documentos nuevos ya salen así.');
    }

    public function reportes(Request $r)
    {
        [$desde, $hasta] = self::rango($r);
        $rango = [$desde->toDateString(), $hasta->toDateString()];
        $fin = Iglesia::puede('igl_finanzas');
        $mon = Iglesia::perfil()->moneda;
        $estados = Miembro::selectRaw('COALESCE(campo_id,0) c, estado, COUNT(*) n')->groupBy('c', 'estado')->get();
        $ninos = Nino::where('activo', true)->selectRaw('COALESCE(campo_id,0) c, COUNT(*) n')->groupBy('c')->pluck('n', 'c');
        $plata = $fin ? Movimiento::vigentes()->where('salida', false)->whereNotIn('tipo', Movimiento::SIN_TOTAL)->where('moneda', $mon)->entre(...$rango)->selectRaw('COALESCE(campo_id,0) c, SUM(monto) t')->groupBy('c')->pluck('t', 'c') : collect();
        $fila = fn ($id, $nombre, $obrero) => ['nombre' => $nombre, 'obrero' => $obrero, 'ninos' => $ninos[$id] ?? 0, 'ingresos' => $fin ? Hoja::dinero($plata[$id] ?? 0, $mon) : '—']
            + collect(['activo', 'pasivo', 'catecumeno', 'amigo'])->mapWithKeys(fn ($e) => [$e => (int) $estados->where('c', $id)->where('estado', $e)->sum('n')])->all();
        $filas = Campo::with('obrero')->orderBy('nombre')->get()->map(fn ($c) => $fila($c->id, $c->nombre, $c->obrero?->nombreCompleto()));
        if (!Iglesia::campoFijo()) {
            $filas->prepend($fila(0, Iglesia::perfil()->nombreIglesia(), Iglesia::perfil()->pastor_nombre));
        }
        $hechos = Historial::whereHas('miembro')->entre(...$rango)->whereNotIn('tipo', ['nota', 'cargo', 'campo'])->selectRaw('tipo, COUNT(*) n')->groupBy('tipo')->orderByDesc('n')->pluck('n', 'tipo');
        $cer = Ceremonia::entre(...$rango)->selectRaw('tipo, COUNT(*) n')->groupBy('tipo')->pluck('n', 'tipo');
        $tarjetas = [['Miembros activos', (int) $estados->where('estado', 'activo')->sum('n')], ['Pasivos', (int) $estados->where('estado', 'pasivo')->sum('n')], ['Catecúmenos', (int) $estados->where('estado', 'catecumeno')->sum('n')],
            ['Amigos', (int) $estados->where('estado', 'amigo')->sum('n')], ['Reconciliados', (int) ($hechos['reconciliacion'] ?? 0)], ['Descarriados', (int) ($hechos['descarrio'] ?? 0)], ['Con el Espíritu Santo', Miembro::where('espiritu_santo', true)->whereNotIn('estado', ['fallecido', 'trasladado'])->count()], ['Bautismos', $cer['bautismo'] ?? 0], ['Presentaciones', $cer['presentacion'] ?? 0], ['Matrimonios', $cer['matrimonio'] ?? 0], ['Niños', (int) $ninos->sum()]];
        $datos = ['tarjetas' => $tarjetas, 'campos' => $filas, 'hechos' => $hechos, 'periodo' => 'Del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y')];
        if ($r->query('formato') === 'pdf') {
            return Hoja::informe('iglesia.pdf.resumen', $datos, 'informe-iglesia.pdf', 'Informe general');
        }
        if ($r->query('formato') === 'excel') {
            $c = fn ($n, $a, $t = 'texto', $x = []) => ['nombre' => $n, 'ancho' => $a, 'tipo' => $t] + $x;

            return Hoja::excel('Informe de la iglesia', $datos['periodo'], [
                ['nombre' => 'Por iglesia', 'totales' => true, 'columnas' => [$c('Iglesia', 30), $c('Pastor u obrero', 30), $c('Activos', 11, 'entero', ['total' => true]), $c('Pasivos', 11, 'entero', ['total' => true]), $c('Catecúmenos', 13, 'entero', ['total' => true]), $c('Amigos', 10, 'entero', ['total' => true]), $c('Niños', 10, 'entero', ['total' => true]), $c('Ingresos', 18)],
                    'filas' => $filas->map(fn ($f) => [$f['nombre'], $f['obrero'], $f['activo'], $f['pasivo'], $f['catecumeno'], $f['amigo'], $f['ninos'], $f['ingresos']])->values()->all()],
                ['nombre' => 'Movimiento', 'totales' => true, 'columnas' => [$c('Hecho', 36), $c('Cantidad', 12, 'entero', ['total' => true])], 'filas' => $hechos->map(fn ($n, $t) => [Iglesia::HECHOS[$t][0] ?? $t, $n])->values()->all()],
            ], 'informe-iglesia.xlsx');
        }

        return view('iglesia.reportes', $datos + compact('desde', 'hasta'));
    }

    /** @return array{0:Carbon,1:Carbon} rango pedido o el mes actual */
    public static function rango(Request $r): array
    {
        $r->validate(['desde' => 'nullable|date|after:1950-01-01', 'hasta' => 'nullable|date|before:2100-01-01|after_or_equal:desde']);

        return [$r->filled('desde') ? Carbon::parse($r->query('desde')) : now()->startOfMonth(), $r->filled('hasta') ? Carbon::parse($r->query('hasta')) : now()->endOfMonth()->startOfDay()];
    }

    // ── Validación pública (sin cuenta) ──

    public function buscarDocumento(Request $r)
    {
        $c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $r->query('codigo')));

        return $c !== '' ? redirect()->route('iglesia.validar', substr($c, 0, 20)) : view('iglesia.validar', ['doc' => null, 'codigo' => null]);
    }

    public function validar(string $codigo)
    {
        $doc = Documento::withoutGlobalScopes()->with('cyber')->where('codigo', strtoupper($codigo))->first();
        $doc?->newQueryWithoutScopes()->whereKey($doc->id)->increment('consultas');

        // De un niño solo se muestra el nombre y la inicial del apellido.
        $titular = $doc && $doc->tipo === 'cert_presentacion' ? preg_replace_callback('/^(\S+).*?(\S)\S*$/u', fn ($x) => $x[1].' '.$x[2].'.', $doc->titular) : $doc?->titular;

        return response()->view('iglesia.validar', ['doc' => $doc, 'codigo' => $codigo, 'titular' => $titular, 'tipo' => $doc ? Emisor::TIPOS[$doc->tipo][0] : null, 'logo' => $doc ? Perfil::where('cyber_id', $doc->cyber_id)->first()?->logoData() : null], $doc ? 200 : 404)
            ->header('Cache-Control', 'no-store');
    }
}
