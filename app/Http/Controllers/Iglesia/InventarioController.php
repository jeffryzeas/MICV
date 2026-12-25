<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Bien;
use App\Models\Iglesia\Directiva;
use App\Models\Iglesia\Movimiento;
use App\Models\Iglesia\Perfil;
use App\Services\Iglesia\Hoja;
use App\Support\Archivos;
use App\Support\Iglesia;
use App\Support\PosPaises;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Bienes de la iglesia con su foto. Lo que ya no está se da de baja, no se borra. */
class InventarioController extends Controller
{
    private function filtrada(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:100', 'categoria' => ['nullable', Rule::in(array_keys(Bien::CATEGORIAS))], 'estado' => ['nullable', Rule::in(array_keys(Bien::ESTADOS))], 'campo' => 'nullable|integer', 'ver' => 'nullable|in:baja']);
        $l = '%'.addcslashes((string) $r->query('q'), '%_\\').'%';

        return Bien::with(['campo', 'responsable', 'directiva'])->delCampo($r->query('campo'))->when($r->query('ver') === 'baja', fn ($q) => $q->whereNotNull('baja_en'), fn ($q) => $q->whereNull('baja_en'))
            ->when($r->query('categoria'), fn ($q, $v) => $q->where('categoria', $v))->when($r->query('estado'), fn ($q, $v) => $q->where('estado', $v))
            ->when($r->query('q'), fn ($q) => $q->where(fn ($w) => $w->where('nombre', 'like', $l)->orWhere('codigo', 'like', $l)->orWhere('marca', 'like', $l)->orWhere('serie', 'like', $l)->orWhere('ubicacion', 'like', $l)))->orderBy('nombre');
    }

    public function index(Request $r)
    {
        $q = $this->filtrada($r);
        if (in_array($r->query('formato'), ['pdf', 'excel'], true)) {
            return $this->exportar($r, $q->get());
        }

        return view('iglesia.inventario.index', ['bienes' => (clone $q)->paginate(24)->withQueryString(), 'piezas' => (int) (clone $q)->sum('cantidad'), 'valor' => (clone $q)->withoutEagerLoads()->reorder()->whereNotNull('valor')->selectRaw('moneda, SUM(valor * cantidad) t')->groupBy('moneda')->toBase()->pluck('t', 'moneda'),
            'cuenta' => Bien::delCampo($r->query('campo'))->whereNull('baja_en')->selectRaw('categoria, COUNT(*) n')->groupBy('categoria')->pluck('n', 'categoria')]);
    }

    private function exportar(Request $r, $bienes)
    {
        Actividad::registrar('iglesia_exportar', $bienes->count().' bienes');
        if ($r->query('formato') === 'pdf') {
            return Hoja::informe('iglesia.pdf.inventario', ['bienes' => $bienes], 'inventario.pdf', 'Inventario', true);
        }
        $c = fn ($n, $a, $t = 'texto') => ['nombre' => $n, 'ancho' => $a, 'tipo' => $t];

        return Hoja::excel('Inventario de bienes', null, [['nombre' => 'Inventario', 'columnas' => [$c('Código', 12), $c('Bien', 34), $c('Tipo', 24), $c('Cantidad', 11, 'entero'), $c('Estado', 15), $c('Marca', 20), $c('Serie', 20), $c('Dónde está', 26), $c('A cargo de', 30), $c('Iglesia', 26), $c('Origen', 14), $c('Desde', 13, 'fecha'), $c('Valor de cada uno', 18, 'decimal'), $c('Moneda', 10)],
            'filas' => $bienes->map(fn ($b) => [$b->codigo, $b->nombre, Bien::CATEGORIAS[$b->categoria] ?? '', $b->cantidad, Bien::ESTADOS[$b->estado] ?? '', $b->marca, $b->serie, $b->ubicacion, $b->responsable?->nombreCompleto(), Iglesia::nombreDe($b), Bien::ORIGENES[$b->origen] ?? '', $b->adquirido_en?->toDateString(), $b->valor !== null ? (float) $b->valor : null, $b->moneda])->all()]], 'inventario.xlsx');
    }

    public function create(Request $r)
    {
        $mov = $r->filled('movimiento') && Iglesia::puede('igl_finanzas') ? Movimiento::find($r->integer('movimiento')) : null;
        $b = new Bien(['cantidad' => 1, 'estado' => 'bueno', 'moneda' => Iglesia::perfil()->moneda, 'adquirido_en' => now()]);
        if ($mov) { // viene de una compra o de una donación material: se llena solo
            $x = $mov->detalle[$r->integer('renglon')] ?? null;
            $b->fill(['movimiento_id' => $mov->id, 'nombre' => $x['d'] ?? $mov->concepto, 'cantidad' => max(1, (int) ($x['c'] ?? 1)), 'valor' => $x['p'] ?? ($mov->monto > 0 && !$x ? $mov->monto : null), 'moneda' => $mov->moneda, 'origen' => $mov->esMaterial() ? 'donacion' : 'compra', 'donante' => $mov->esMaterial() ? $mov->quien() : null, 'adquirido_en' => $mov->fecha, 'campo_id' => $mov->campo_id, 'directiva_id' => $mov->directiva_id]);
        }

        return view('iglesia.inventario.form', ['b' => $b, 'directivas' => Directiva::where('activa', true)->orderBy('nombre')->get()]);
    }

    public function edit(Bien $bien)
    {
        return view('iglesia.inventario.form', ['b' => $bien, 'directivas' => Directiva::orderBy('nombre')->get()]);
    }

    public function store(Request $r)
    {
        return $this->guardar($r, new Bien);
    }

    public function update(Request $r, Bien $bien)
    {
        return $this->guardar($r, $bien);
    }

    private function guardar(Request $r, Bien $b)
    {
        $neg = Iglesia::negocioId();
        $existe = fn ($t) => ['nullable', 'integer', Rule::exists($t, 'id')->where('cyber_id', $neg)];
        $d = $r->validate(['nombre' => 'required|string|max:150', 'categoria' => ['required', Rule::in(array_keys(Bien::CATEGORIAS))], 'cantidad' => 'required|integer|min:1|max:100000', 'estado' => ['required', Rule::in(array_keys(Bien::ESTADOS))], 'marca' => 'nullable|string|max:120', 'serie' => 'nullable|string|max:80', 'ubicacion' => 'nullable|string|max:150',
            'responsable_id' => $existe('igl_miembros'), 'directiva_id' => $existe('igl_directivas'), 'campo_id' => $existe('igl_campos'), 'movimiento_id' => $existe('igl_movimientos'), 'origen' => ['required', Rule::in(array_keys(Bien::ORIGENES))], 'donante' => 'nullable|string|max:150', 'adquirido_en' => 'nullable|date|before_or_equal:today',
            'valor' => 'nullable|numeric|min:0|max:999999999', 'moneda' => ['required', Rule::in(array_unique(array_column(PosPaises::PAISES, 0)))], 'notas' => 'nullable|string|max:1000', 'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:51200']], [], ['nombre' => 'nombre del bien']);
        unset($d['foto']);
        $vieja = null;
        if ($r->hasFile('foto') || $r->boolean('quitar_foto')) {
            $vieja = $b->foto;
            $d['foto'] = $r->hasFile('foto') ? Archivos::guardarImagen($r->file('foto'), 'iglesia/bienes', 1200) : null;
        }
        DB::transaction(function () use ($b, $d, $neg) {
            if (!$b->exists) {
                $b->codigo = Perfil::siguiente($neg, 'bien', 'INV', 4, false);
            }
            $b->fill($d)->save();
        });
        Archivos::borrar($vieja);
        Actividad::registrar('iglesia_bien', $b->codigo);

        return redirect()->route('iglesia.inventario.show', $b)->with('mensaje', $b->nombre.' guardado con el código '.$b->codigo.'.');
    }

    public function show(Bien $bien)
    {
        return view('iglesia.inventario.show', ['b' => $bien->load(['campo', 'responsable', 'directiva', 'movimiento'])]);
    }

    public function foto(Bien $bien)
    {
        abort_unless(Archivos::existe($bien->foto), 404);

        return Storage::disk(Archivos::DISCO)->response($bien->foto, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function baja(Request $r, Bien $bien)
    {
        if ($bien->baja_en) {
            $bien->update(['baja_en' => null, 'baja_motivo' => null]);

            return back()->with('mensaje', 'Volvió al inventario.');
        }
        $d = $r->validate(['motivo' => 'required|string|max:255']);
        $bien->update(['baja_en' => now()->toDateString(), 'baja_motivo' => $d['motivo']]);
        Actividad::registrar('iglesia_bien_baja', $bien->codigo.' · '.$d['motivo']);

        return back()->with('mensaje', 'Dado de baja. Queda en la lista de bajas.');
    }
}
