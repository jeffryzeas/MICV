<?php

namespace App\Http\Controllers;

use App\Models\Cyber;
use App\Models\Driver\Enlace;
use App\Models\Driver\Evento;
use App\Models\Driver\Item;
use App\Models\Driver\Permiso;
use App\Models\Driver\Subida;
use App\Models\Driver\Version;
use App\Models\User;
use App\Services\Driver\Acceso;
use App\Services\Driver\Almacen;
use App\Services\Driver\Avisos;
use App\Services\Driver\Entrega;
use App\Services\Driver\Presentador;
use App\Services\MotorPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class DriverController extends Controller
{
    public function __construct(private Acceso $acceso, private Almacen $almacen, private Entrega $entrega) {}

    /** Los abort() de Laravel también son RuntimeException: esos deben salir tal cual (403, 404…). */
    private function propagar(RuntimeException $e): void
    {
        if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            throw $e;
        }
    }

    private function presentador(): Presentador
    {
        return Presentador::privado($this->acceso);
    }

    private function dueno(Request $r): void
    {
        abort_unless($this->acceso->esDueno($r->user()), 403, 'Solo el administrador puede hacer esto.');
    }

    private function buscarItem(string $uuid, bool $incluirPapelera = false): Item
    {
        abort_unless(Str::isUuid($uuid), 404);
        $i = Item::where('uuid', $uuid)->when(!$incluirPapelera, fn ($q) => $q->whereNull('eliminado_en'))->first();
        abort_unless($i, 404, 'Ese archivo ya no existe.');

        return $i;
    }

    private function verOFallar(Request $r, string $uuid): Item
    {
        $i = $this->buscarItem($uuid, $this->acceso->esDueno($r->user()));
        abort_unless($this->acceso->puedeVer($r->user(), $i), 404, 'Ese archivo ya no existe o no tiene acceso.');

        return $i;
    }

    private function editarOFallar(Request $r, string $uuid): Item
    {
        $i = $this->verOFallar($r, $uuid);
        abort_unless($this->acceso->puedeEditar($r->user(), $i), 403, 'Solo tiene permiso para ver.');

        return $i;
    }

    private function carpetaDestino(Request $r, ?string $uuid): ?Item
    {
        if (!$uuid) {
            $this->dueno($r); // solo el admin guarda en la raíz de su unidad

            return null;
        }
        $c = $this->editarOFallar($r, $uuid);
        abort_unless($c->esCarpeta(), 422, 'El destino debe ser una carpeta.');

        return $c;
    }

    /** IDs de los elementos (de la lista) que tienen permisos o enlaces, para marcarlos como compartidos. */
    private function compartidos(iterable $items): array
    {
        $ids = collect($items)->pluck('id')->all();
        if (!$ids) {
            return [];
        }
        $con = Permiso::whereIn('item_id', $ids)->pluck('item_id')->merge(Enlace::whereIn('item_id', $ids)->where('activo', true)->pluck('item_id'));

        return array_fill_keys($con->unique()->all(), true);
    }

    private function lista(Request $r, iterable $items): array
    {
        $u = $r->user();
        $comp = $this->acceso->esDueno($u) ? $this->compartidos($items) : [];

        return collect($items)->map(fn (Item $i) => $this->presentador()->item($i, $u, null, $comp))->values()->all();
    }

    // ───────────── páginas ─────────────

    public function index(Request $r)
    {
        $u = $r->user();

        return view('driver.index', [
            'arranque' => [
                'dueno' => $this->acceso->esDueno($u),
                'trozo' => Almacen::trozo(),
                'carpeta' => Str::isUuid((string) $r->query('c')) ? $r->query('c') : null,
                'archivo' => Str::isUuid((string) $r->query('f')) ? $r->query('f') : null,
                'base' => url('driver'),
                'pdf' => \App\Support\HerramientasPdf::puedeUsar($u),
                'usuario' => $u->id,
            ],
        ]);
    }

    // ───────────── listas ─────────────

    public function listar(Request $r): JsonResponse
    {
        $u = $r->user();
        $dueno = $this->acceso->esDueno($u);
        $vista = (string) $r->query('vista', $dueno ? 'unidad' : 'compartido');
        $carpeta = null;
        $items = collect();
        $ruta = [];
        $rol = $dueno ? 'dueno' : null;

        if ($r->filled('carpeta')) {
            $carpeta = $this->verOFallar($r, (string) $r->query('carpeta'));
            abort_unless($carpeta->esCarpeta(), 422);
            $items = $carpeta->hijos()->vivos()->get();
            $rol = $this->acceso->nivel($u, $carpeta)['rol'];
            foreach ($carpeta->ruta() as $c) {
                if ($dueno || $this->acceso->puedeVer($u, $c)) {
                    $ruta[] = ['id' => $c->uuid, 'nombre' => $c->nombre];
                }
            }
            $vista = 'carpeta';
            $carpeta->forceFill(['ultimo_acceso' => now()])->saveQuietly();
        } elseif ($vista === 'unidad') {
            $this->dueno($r);
            $items = Item::vivos()->whereNull('parent_id')->get();
        } elseif ($vista === 'compartido') {
            $items = $dueno
                ? Item::vivos()->where(fn ($q) => $q->whereHas('permisos')->orWhereHas('enlaces', fn ($e) => $e->where('activo', true)))->latest('updated_at')->limit(500)->get()
                : $this->acceso->raicesCompartidas($u);
        } elseif ($vista === 'recientes') {
            $items = $this->accesibles($u)->where('tipo', 'archivo')->sortByDesc(fn ($i) => max($i->updated_at?->timestamp, $i->ultimo_acceso?->timestamp))->take(80)->values();
        } elseif ($vista === 'favoritos') {
            $this->dueno($r);
            $items = Item::vivos()->where('favorito', true)->get();
        } elseif ($vista === 'papelera') {
            $this->dueno($r);
            $items = Item::whereNotNull('eliminado_en')->whereColumn('eliminado_raiz_id', 'id')->latest('eliminado_en')->get();
        } elseif ($vista === 'buscar') {
            $q = trim((string) $r->query('q'));
            abort_if(mb_strlen($q) < 1, 422);
            $palabras = array_filter(preg_split('/\s+/u', mb_strtolower($q)));
            $items = $this->accesibles($u, function ($consulta) use ($palabras, $r) {
                foreach ($palabras as $p) {
                    $consulta->whereRaw('LOWER(nombre) LIKE ?', ['%'.addcslashes($p, '%_\\').'%']);
                }
                if ($r->filled('clase')) {
                    $consulta->where('clase', $r->query('clase'));
                }
            })->take(300)->values();
        } else {
            abort(404);
        }

        return response()->json([
            'vista' => $vista,
            'carpeta' => $carpeta ? $this->presentador()->item($carpeta, $u) : null,
            'ruta' => $ruta,
            'rol' => $rol,
            'items' => $this->lista($r, $items),
            'espacio' => $dueno ? $this->almacen->espacio() : null,
        ]);
    }

    /** Todo lo que el usuario puede ver (el admin: todo; los demás: lo compartido y lo que está adentro). */
    private function accesibles(User $u, ?callable $filtro = null)
    {
        if ($this->acceso->esDueno($u)) {
            $q = Item::vivos();
            if ($filtro) {
                $filtro($q);
            }

            return $q->latest('updated_at')->limit(2000)->get();
        }
        $ids = [];
        foreach ($this->acceso->raicesCompartidas($u) as $raiz) {
            $ids[] = $raiz->id;
            $ids = array_merge($ids, $raiz->descendientesIds());
            if (count($ids) > 20000) {
                break;
            }
        }
        $q = Item::vivos()->whereIn('id', array_unique($ids));
        if ($filtro) {
            $filtro($q);
        }

        return $q->latest('updated_at')->limit(2000)->get();
    }

    public function detalle(Request $r, string $item): JsonResponse
    {
        $i = $this->verOFallar($r, $item);
        $u = $r->user();
        $dueno = $this->acceso->esDueno($u);
        $ruta = [];
        foreach (array_slice($i->ruta(), 0, -1) as $c) {
            if ($dueno || $this->acceso->puedeVer($u, $c)) {
                $ruta[] = ['id' => $c->uuid, 'nombre' => $c->nombre];
            }
        }
        $d = [
            'item' => $this->presentador()->item($i, $u, null, $dueno ? $this->compartidos([$i]) : []),
            'ruta' => $ruta,
            'descripcion' => $i->descripcion,
            'creado_por' => $i->creado_por ? User::find($i->creado_por)?->name : null,
            'contenido' => $i->esCarpeta() ? ['carpetas' => Item::vivos()->whereIn('id', $i->descendientesIds())->where('tipo', 'carpeta')->count(), 'archivos' => Item::vivos()->whereIn('id', $ids = $i->descendientesIds())->where('tipo', 'archivo')->count(), 'tamano' => (int) Item::vivos()->whereIn('id', $ids)->sum('tamano')] : null,
        ];
        if ($i->tipo === 'archivo') {
            $d['versiones'] = $i->versiones()->with('autor:id,name')->get()->map(fn (Version $v) => [
                'id' => $v->id, 'numero' => $v->numero, 'tamano' => $v->tamano, 'fecha' => $v->created_at?->toIso8601String(), 'nota' => $v->nota,
                'autor' => $v->autor?->name, 'actual' => $v->id === $i->version_id,
                'descarga' => $this->acceso->puedeDescargar($u, $i) ? route('driver.archivo', ['item' => $i->uuid, 'accion' => 'descargar', 'version' => $v->id]) : null,
            ]);
        }
        if ($dueno) {
            $d['permisos'] = $i->permisos()->with(['usuario:id,name,usuario,email,rol', 'cyber:id,nombre'])->get()->map(fn (Permiso $p) => $this->permisoJson($p));
            $d['heredados'] = Permiso::whereIn('item_id', array_slice($i->ancestrosIds(), 0, -1))->with(['usuario:id,name', 'cyber:id,nombre', 'item:id,nombre'])->get()
                ->map(fn (Permiso $p) => ['quien' => $p->usuario?->name ?? ('Negocio: '.$p->cyber?->nombre), 'rol' => $p->rol, 'desde' => $p->item?->nombre]);
            $d['enlaces'] = $i->enlaces()->latest()->get()->map(fn (Enlace $e) => $this->enlaceJson($e));
            $d['eventos'] = Evento::where('item_id', $i->id)->with('usuario:id,name')->latest('id')->limit(60)->get()->map(fn (Evento $e) => $this->eventoJson($e));
        }

        return response()->json($d);
    }

    /** Estado de la vista previa (para seguir el avance de un video que se está preparando). */
    public function estado(Request $r, string $item): JsonResponse
    {
        $i = $this->verOFallar($r, $item);

        return response()->json($this->presentador()->item($i, $r->user()));
    }

    // ───────────── crear y subir ─────────────

    public function crearCarpeta(Request $r): JsonResponse
    {
        $d = $r->validate(['nombre' => 'required|string|max:200', 'carpeta' => 'nullable|string', 'color' => 'nullable|string|max:20']);
        $padre = $this->carpetaDestino($r, $d['carpeta'] ?? null);
        try {
            $c = $this->almacen->crearCarpeta($r->user(), $padre, $d['nombre'], $d['color'] ?? null);
        } catch (RuntimeException $e) {
            $this->propagar($e);
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['item' => $this->presentador()->item($c, $r->user())]);
    }

    public function iniciarSubida(Request $r): JsonResponse
    {
        $d = $r->validate([
            'nombre' => 'required|string|max:255', 'tamano' => 'required|integer|min:0',
            'carpeta' => 'nullable|string', 'ruta' => 'nullable|string|max:1000',
            'conflicto' => 'nullable|in:version,copia', 'reemplazar' => 'nullable|string',
        ]);
        $u = $r->user();
        try {
            $reemplaza = null;
            if (!empty($d['reemplazar'])) {
                $reemplaza = $this->editarOFallar($r, $d['reemplazar']);
                abort_if($reemplaza->esCarpeta(), 422);
                $padre = $reemplaza->padre;
            } else {
                $padre = $this->carpetaDestino($r, $d['carpeta'] ?? null);
                if (!empty($d['ruta'])) { // subida de una carpeta completa
                    $padre = $this->almacen->asegurarRuta($u, $padre, dirname(str_replace('\\', '/', $d['ruta'])) === '.' ? '' : dirname(str_replace('\\', '/', $d['ruta'])));
                }
                $existente = $this->almacen->buscarPorNombre($padre?->id, $padre?->owner_id ?? $u->id, Almacen::limpiarNombre($d['nombre']));
                if ($existente && empty($d['conflicto'])) {
                    return response()->json(['conflicto' => true, 'existente' => $existente->nombre], 409);
                }
                if ($existente && $d['conflicto'] === 'version' && $this->acceso->puedeEditar($u, $existente)) {
                    $reemplaza = $existente;
                }
            }
            $s = $this->almacen->iniciarSubida($u, $padre, $reemplaza?->nombre ?? $d['nombre'], (int) $d['tamano'], $reemplaza);
        } catch (RuntimeException $e) {
            $this->propagar($e);
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['subida' => $s->id, 'trozo' => Almacen::trozo(), 'recibido' => 0]);
    }

    private function subida(Request $r, string $id): Subida
    {
        $s = Str::isUuid($id) ? Subida::whereKey($id)->where('user_id', $r->user()->id)->first() : null;
        abort_unless($s, 404, 'La subida ya no existe. Vuelva a intentarlo.');

        return $s;
    }

    public function trozo(Request $r, string $subida): JsonResponse
    {
        $s = $this->subida($r, $subida);
        $r->validate(['indice' => 'required|integer|min:0', 'trozo' => 'required|file']);
        try {
            $s = $this->almacen->recibirTrozo($s, (int) $r->input('indice'), $r->file('trozo'));
        } catch (RuntimeException $e) {
            $this->propagar($e);
            return response()->json(['message' => $e->getMessage(), 'recibido' => $s->recibido, 'trozos' => $s->trozos], 409);
        }

        return response()->json(['recibido' => (int) $s->recibido, 'trozos' => $s->trozos]);
    }

    public function estadoSubida(Request $r, string $subida): JsonResponse
    {
        $s = $this->subida($r, $subida);

        return response()->json(['recibido' => (int) $s->recibido, 'trozos' => $s->trozos, 'tamano' => (int) $s->tamano]);
    }

    public function terminarSubida(Request $r, string $subida): JsonResponse
    {
        $s = $this->subida($r, $subida);
        try {
            $i = $this->almacen->terminarSubida($s, $r->user());
        } catch (RuntimeException $e) {
            $this->propagar($e);
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['item' => $this->presentador()->item($i->fresh(), $r->user())]);
    }

    public function cancelarSubida(Request $r, string $subida): JsonResponse
    {
        $this->almacen->cancelarSubida($this->subida($r, $subida));

        return response()->json(['ok' => true]);
    }

    // ───────────── organizar ─────────────

    public function actualizar(Request $r, string $item): JsonResponse
    {
        $d = $r->validate(['nombre' => 'sometimes|string|max:200', 'color' => 'sometimes|nullable|string|max:20', 'favorito' => 'sometimes|boolean', 'descripcion' => 'sometimes|nullable|string|max:2000']);
        $i = $this->editarOFallar($r, $item);
        try {
            if (array_key_exists('nombre', $d)) {
                $this->almacen->renombrar($i, $d['nombre'], $r->user());
            }
            if (array_key_exists('favorito', $d)) {
                $this->dueno($r);
                $i->forceFill(['favorito' => $d['favorito']])->saveQuietly();
            }
            if (array_key_exists('color', $d) && $i->esCarpeta()) {
                $i->update(['color' => in_array($d['color'], ['azul', 'verde', 'oro', 'rojo', 'morado', 'gris', 'rosa', 'cian', null], true) ? $d['color'] : null]);
            }
            if (array_key_exists('descripcion', $d)) {
                $i->update(['descripcion' => $d['descripcion']]);
            }
        } catch (RuntimeException $e) {
            $this->propagar($e);
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['item' => $this->presentador()->item($i->fresh(), $r->user())]);
    }

    private function varios(Request $r, bool $papelera = false): array
    {
        $r->validate(['items' => 'required|array|max:1000', 'items.*' => 'string']);

        return collect($r->input('items'))->map(fn ($id) => $papelera ? $this->buscarItem((string) $id, true) : $this->editarOFallar($r, (string) $id))->all();
    }

    public function mover(Request $r): JsonResponse
    {
        $items = $this->varios($r);
        $destino = $this->carpetaDestino($r, $r->input('destino'));
        $errores = [];
        foreach ($items as $i) {
            try {
                // Quien solo tiene permiso sobre una carpeta compartida no puede sacar cosas de ella.
                if (!$this->acceso->esDueno($r->user()) && $destino === null) {
                    throw new RuntimeException('No tiene permiso para mover a esa ubicación.');
                }
                $this->almacen->mover($i, $destino, $r->user());
            } catch (RuntimeException $e) {
            $this->propagar($e);
                $errores[] = $i->nombre.': '.$e->getMessage();
            }
        }

        return response()->json(['ok' => !$errores, 'errores' => $errores], $errores && count($errores) === count($items) ? 422 : 200);
    }

    public function copiar(Request $r): JsonResponse
    {
        $items = collect($r->validate(['items' => 'required|array|max:200', 'items.*' => 'string'])['items'])->map(fn ($id) => $this->verOFallar($r, (string) $id));
        $destino = $this->carpetaDestino($r, $r->input('destino'));
        $nuevos = [];
        try {
            foreach ($items as $i) {
                abort_unless($this->acceso->puedeDescargar($r->user(), $i), 403, 'No tiene permiso para copiar «'.$i->nombre.'».');
                $nuevos[] = $this->almacen->copiar($i, $destino, $r->user());
            }
        } catch (RuntimeException $e) {
            $this->propagar($e);
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['items' => $this->lista($r, $nuevos)]);
    }

    public function papelera(Request $r): JsonResponse
    {
        foreach ($this->varios($r) as $i) {
            $this->almacen->aPapelera($i, $r->user());
        }

        return response()->json(['ok' => true]);
    }

    public function restaurar(Request $r): JsonResponse
    {
        $this->dueno($r);
        foreach ($this->varios($r, true) as $i) {
            if ($i->eliminado_en) {
                $this->almacen->restaurar($i, $r->user());
            }
        }

        return response()->json(['ok' => true]);
    }

    public function eliminar(Request $r): JsonResponse
    {
        $this->dueno($r);
        foreach ($this->varios($r, true) as $i) {
            abort_unless($i->eliminado_en, 422, 'Primero envíe «'.$i->nombre.'» a la papelera.');
            $this->almacen->eliminarDefinitivo($i);
        }

        return response()->json(['ok' => true]);
    }

    public function vaciarPapelera(Request $r): JsonResponse
    {
        $this->dueno($r);
        $n = 0;
        foreach (Item::whereNotNull('eliminado_en')->whereColumn('eliminado_raiz_id', 'id')->get() as $i) {
            $this->almacen->eliminarDefinitivo($i);
            $n++;
        }

        return response()->json(['ok' => true, 'eliminados' => $n]);
    }

    // ───────────── versiones ─────────────

    public function restaurarVersion(Request $r, string $item, int $version): JsonResponse
    {
        $i = $this->editarOFallar($r, $item);
        $this->almacen->restaurarVersion($i, Version::findOrFail($version), $r->user());

        return response()->json(['ok' => true]);
    }

    public function eliminarVersion(Request $r, string $item, int $version): JsonResponse
    {
        $this->dueno($r);
        $i = $this->buscarItem($item);
        try {
            $this->almacen->eliminarVersion($i, Version::findOrFail($version), $r->user());
        } catch (RuntimeException $e) {
            $this->propagar($e);
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    // ───────────── compartir con usuarios y negocios ─────────────

    public function buscarPersonas(Request $r): JsonResponse
    {
        $this->dueno($r);
        $q = trim((string) $r->query('q'));
        $usuarios = User::where('id', '!=', $r->user()->id)->where('activo', true)
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('usuario', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
            ->with('cyber:id,nombre')->orderBy('name')->limit(15)->get()
            ->map(fn (User $u) => ['tipo' => 'usuario', 'id' => $u->id, 'nombre' => $u->name, 'detalle' => trim(($u->usuario ?? '').' · '.match ($u->rol) { 'admin' => 'Administrador', 'cyber' => 'Negocio'.($u->cyber ? ': '.$u->cyber->nombre : ''), default => 'Cliente' }, ' ·'), 'email' => $u->email]);
        $negocios = Cyber::where('activo', true)->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('nombre', 'like', "%{$q}%")->orWhere('codigo', 'like', "%{$q}%")))
            ->orderBy('nombre')->limit(8)->get()
            ->map(fn (Cyber $c) => ['tipo' => 'negocio', 'id' => $c->id, 'nombre' => $c->nombre, 'detalle' => 'Todo el personal del negocio · '.$c->codigo]);

        return response()->json(['resultados' => $negocios->concat($usuarios)->values()]);
    }

    public function compartir(Request $r, string $item): JsonResponse
    {
        $this->dueno($r);
        $i = $this->buscarItem($item);
        $d = $r->validate([
            'personas' => 'required|array|min:1|max:50', 'personas.*.tipo' => 'required|in:usuario,negocio', 'personas.*.id' => 'required|integer',
            'rol' => 'required|in:ver,editar', 'descargar' => 'boolean', 'vence_en' => 'nullable|date|after:now', 'avisar' => 'boolean',
        ]);
        $avisar = [];
        foreach ($d['personas'] as $p) {
            $clave = $p['tipo'] === 'usuario' ? 'user_id' : 'cyber_id';
            if ($p['tipo'] === 'usuario') {
                $u = User::where('activo', true)->find($p['id']);
                if (!$u || $u->esAdmin()) {
                    continue;
                }
                $avisar[] = $u;
            } else {
                $c = Cyber::find($p['id']);
                if (!$c) {
                    continue;
                }
                $avisar = array_merge($avisar, User::where('cyber_id', $c->id)->where('activo', true)->limit(200)->get()->all());
            }
            Permiso::updateOrCreate(['item_id' => $i->id, $clave => $p['id']], [
                'rol' => $d['rol'], 'descargar' => $d['descargar'] ?? true, 'vence_en' => $d['vence_en'] ?? null, 'creado_por' => $r->user()->id,
            ]);
        }
        $this->almacen->evento($i, $r->user(), 'compartir', count($d['personas']).' persona(s) · '.($d['rol'] === 'editar' ? 'puede editar' : 'puede ver'));
        $avisados = ($d['avisar'] ?? true) ? app(Avisos::class)->compartido($r->user(), $avisar, $i, $d['rol']) : 0;

        return response()->json(['ok' => true, 'avisados' => $avisados, 'permisos' => $i->permisos()->with(['usuario:id,name,usuario,email,rol', 'cyber:id,nombre'])->get()->map(fn ($p) => $this->permisoJson($p))]);
    }

    public function actualizarPermiso(Request $r, Permiso $permiso): JsonResponse
    {
        $this->dueno($r);
        $d = $r->validate(['rol' => 'sometimes|in:ver,editar', 'descargar' => 'sometimes|boolean', 'vence_en' => 'sometimes|nullable|date']);
        $permiso->update($d);

        return response()->json(['permiso' => $this->permisoJson($permiso->fresh(['usuario', 'cyber']))]);
    }

    public function quitarPermiso(Request $r, Permiso $permiso): JsonResponse
    {
        $this->dueno($r);
        $this->almacen->evento($permiso->item, $r->user(), 'compartir', 'Quitó el acceso a '.($permiso->usuario?->name ?? $permiso->cyber?->nombre));
        $permiso->delete();

        return response()->json(['ok' => true]);
    }

    private function permisoJson(Permiso $p): array
    {
        return [
            'id' => $p->id, 'tipo' => $p->user_id ? 'usuario' : 'negocio',
            'nombre' => $p->usuario?->name ?? $p->cyber?->nombre, 'detalle' => $p->usuario ? ($p->usuario->email ?: $p->usuario->usuario) : 'Todo el personal del negocio',
            'rol' => $p->rol, 'descargar' => $p->descargar, 'vence_en' => $p->vence_en?->toIso8601String(), 'vencido' => $p->vence_en?->isPast() ?? false,
        ];
    }

    // ───────────── enlaces públicos ─────────────

    public function crearEnlace(Request $r, string $item): JsonResponse
    {
        $this->dueno($r);
        $i = $this->buscarItem($item);
        $d = $this->datosEnlace($r);
        $e = Enlace::create($d + ['item_id' => $i->id, 'token' => Str::random(32), 'creado_por' => $r->user()->id])->refresh();
        $this->almacen->evento($i, $r->user(), 'enlace', 'Enlace público creado'.($e->clave ? ' con contraseña' : ''), $e->id);

        return response()->json(['enlace' => $this->enlaceJson($e)]);
    }

    public function actualizarEnlace(Request $r, Enlace $enlace): JsonResponse
    {
        $this->dueno($r);
        $enlace->update($this->datosEnlace($r, $enlace));

        return response()->json(['enlace' => $this->enlaceJson($enlace->fresh())]);
    }

    public function quitarEnlace(Request $r, Enlace $enlace): JsonResponse
    {
        $this->dueno($r);
        $this->almacen->evento($enlace->item, $r->user(), 'enlace', 'Enlace eliminado', null);
        $enlace->delete();

        return response()->json(['ok' => true]);
    }

    private function datosEnlace(Request $r, ?Enlace $actual = null): array
    {
        $d = $r->validate([
            'etiqueta' => 'nullable|string|max:120', 'clave' => 'nullable|string|min:4|max:100', 'quitar_clave' => 'boolean',
            'vence_en' => 'nullable|date', 'descargar' => 'boolean', 'max_descargas' => 'nullable|integer|min:1|max:1000000', 'activo' => 'boolean',
        ]);
        $datos = ['etiqueta' => $d['etiqueta'] ?? $actual?->etiqueta, 'vence_en' => $d['vence_en'] ?? null, 'descargar' => $d['descargar'] ?? true,
            'max_descargas' => $d['max_descargas'] ?? null, 'activo' => $d['activo'] ?? true];
        if (!empty($d['clave'])) {
            $datos['clave'] = Hash::make($d['clave']);
        } elseif (!empty($d['quitar_clave'])) {
            $datos['clave'] = null;
        }

        return $datos;
    }

    private function enlaceJson(Enlace $e): array
    {
        return [
            'id' => $e->id, 'url' => $e->url(), 'etiqueta' => $e->etiqueta, 'clave' => (bool) $e->clave, 'vence_en' => $e->vence_en?->toIso8601String(),
            'descargar' => $e->descargar, 'max_descargas' => $e->max_descargas, 'descargas' => $e->descargas, 'visitas' => $e->visitas,
            'ultimo_acceso' => $e->ultimo_acceso?->toIso8601String(), 'activo' => $e->activo, 'problema' => $e->problema(), 'creado' => $e->created_at?->toIso8601String(),
        ];
    }

    public function enlaces(Request $r): JsonResponse
    {
        $this->dueno($r);
        $lista = Enlace::with('item')->latest()->limit(500)->get()->filter(fn ($e) => $e->item)->map(fn (Enlace $e) => $this->enlaceJson($e) + [
            'item' => $this->presentador()->item($e->item, $r->user()),
        ])->values();

        return response()->json(['enlaces' => $lista]);
    }

    public function actividad(Request $r): JsonResponse
    {
        $this->dueno($r);
        $ev = Evento::with(['usuario:id,name', 'item:id,uuid,nombre,tipo,clase', 'enlace:id,etiqueta'])->latest('id')->limit(200)->get()->map(fn ($e) => $this->eventoJson($e));

        return response()->json(['eventos' => $ev]);
    }

    private function eventoJson(Evento $e): array
    {
        return [
            'accion' => $e->accion, 'detalle' => $e->detalle, 'fecha' => $e->created_at?->toIso8601String(),
            'quien' => $e->usuario?->name ?? ($e->enlace_id ? 'Visitante del enlace'.($e->enlace?->etiqueta ? ' «'.$e->enlace->etiqueta.'»' : '') : 'Alguien'),
            'ip' => $e->ip, 'item' => $e->item ? ['id' => $e->item->uuid, 'nombre' => $e->item->nombre, 'tipo' => $e->item->tipo, 'clase' => $e->item->clase] : null,
        ];
    }

    // ───────────── archivos ─────────────

    public function archivo(Request $r, string $item, string $accion)
    {
        $i = $this->verOFallar($r, $item);
        abort_if($i->esCarpeta(), 404);
        $u = $r->user();
        switch ($accion) {
            case 'descargar':
                abort_unless($this->acceso->puedeDescargar($u, $i), 403, 'No tiene permiso para descargar este archivo.');
                $this->almacen->evento($i, $u, 'descargar', $r->filled('version') ? 'Versión anterior' : null);

                return $this->entrega->descargar($i, $r->filled('version') ? (int) $r->query('version') : null);
            case 'ver':
                if (!$r->headers->has('Range')) {
                    $i->forceFill(['ultimo_acceso' => now()])->saveQuietly();
                }
                if (!$this->acceso->puedeDescargar($u, $i) && !in_array($i->clase, ['imagen', 'video', 'audio'], true)) {
                    abort(403, 'Este archivo solo se puede ver en la vista previa.');
                }

                return in_array($i->clase, ['video', 'audio'], true) ? $this->rangoCorto($r, $this->entrega->ver($i)) : $this->entrega->ver($i);
            case 'medio':
                return $this->rangoCorto($r, $this->entrega->medio($i));
            case 'hls':
                return $this->entrega->pedacito($i, (string) $r->query('n', 'lista'), fn (string $n) => route('driver.archivo', ['item' => $i->uuid, 'accion' => 'hls', 'n' => $n, 'v' => $i->version_id]));
            case 'mini': case 'previa': case 'sprite':
                return $this->entrega->derivado($i, $accion);
            case 'pagina':
                return $this->entrega->pagina($i, (int) $r->query('n'), (int) $r->query('ancho', 1200));
            case 'texto':
                return response()->json($this->entrega->texto($i));
        }
        abort(404);
    }

    /**
     * Los reproductores piden «desde aquí hasta el final»: se entrega por partes de 8 MB (el navegador pide la siguiente sola),
     * así un video largo no queda en un pedido eterno que el servidor termina cortando.
     */
    public static function rangoCorto(Request $r, \Symfony\Component\HttpFoundation\BinaryFileResponse $res): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        if (preg_match('/^bytes=(\d+)-$/D', (string) $r->headers->get('Range'), $m)) {
            $r->headers->set('Range', 'bytes='.$m[1].'-'.((int) $m[1] + \App\Services\ChatCifrado::PARTE_MEDIO - 1));
        }

        return $res;
    }

    public function zip(Request $r)
    {
        $r->validate(['items' => 'required|array|max:1000', 'items.*' => 'string']);
        $u = $r->user();
        $items = collect($r->input('items'))->map(fn ($id) => $this->verOFallar($r, (string) $id));
        try {
            $ruta = $this->almacen->zip($items, fn (Item $i) => $this->acceso->puedeDescargar($u, $i));
        } catch (RuntimeException $e) {
            $this->propagar($e);
            return back()->with('error', $e->getMessage());
        }
        foreach ($items as $i) {
            $this->almacen->evento($i, $u, 'descargar', 'En ZIP');
        }
        $nombre = $items->count() === 1 ? $items->first()->nombre.'.zip' : 'Driver '.now()->format('Y-m-d H.i').'.zip';

        return $this->entrega->zip($ruta, $nombre);
    }

    // ───────────── Herramientas PDF ─────────────

    /** Abre un PDF del Driver en el editor de Herramientas PDF; al terminar se puede guardar como nueva versión. */
    public function abrirEnPdf(Request $r, string $item): JsonResponse
    {
        $i = $this->verOFallar($r, $item);
        abort_unless(\App\Support\HerramientasPdf::puedeUsar($r->user()), 403, 'No tiene acceso a las Herramientas PDF.');
        abort_unless($i->clase === 'pdf' && $this->acceso->puedeDescargar($r->user(), $i), 422, 'Solo se pueden abrir archivos PDF.');
        $motor = app(MotorPdf::class);
        $t = $motor->crear($r->user());
        $motor->agregarDesdeRuta($t, $r->user(), $this->almacen->absoluta($i->version->ruta), $i->nombre);

        return response()->json(['url' => route('pdf.editor', ['trabajo' => $t, 'driver' => $i->uuid])]);
    }

    /** Guarda en el Driver un resultado de Herramientas PDF: como nueva versión o como archivo nuevo junto al original. */
    public function guardarDesdePdf(Request $r, string $item): JsonResponse
    {
        $d = $r->validate(['trabajo' => 'required|uuid', 'corrida' => 'required|string', 'archivo' => 'required|string', 'modo' => 'required|in:version,copia']);
        $i = $this->editarOFallar($r, $item);
        $motor = app(MotorPdf::class);
        abort_unless($motor->meta($d['trabajo'], $r->user()), 404);
        $ruta = $motor->resultado($d['trabajo'], $d['corrida'], $d['archivo']);
        abort_unless($ruta, 404, 'El resultado ya no está disponible.');
        $nombre = $d['modo'] === 'version' ? $i->nombre : $d['archivo'];
        $datos = $this->almacen->guardarArchivo($ruta, $nombre, $r->user(), true);
        $nuevo = $d['modo'] === 'version'
            ? $this->almacen->nuevaVersion($i, $datos, $r->user(), 'Editado con Herramientas PDF')
            : $this->almacen->crearArchivo($r->user(), $i->padre, $nombre, $datos);

        return response()->json(['item' => $this->presentador()->item($nuevo, $r->user()), 'url' => route('driver.index', ['f' => $nuevo->uuid])]);
    }

    /** Convierte un documento de Office o una imagen a PDF y lo guarda junto al original. */
    public function convertirPdf(Request $r, string $item): JsonResponse
    {
        $i = $this->verOFallar($r, $item);
        abort_unless($this->acceso->puedeDescargar($r->user(), $i), 403);
        $padre = $i->padre;
        abort_unless($padre ? $this->acceso->puedeEditar($r->user(), $padre) : $this->acceso->esDueno($r->user()), 403, 'No tiene permiso para guardar en esta carpeta.');
        abort_unless(in_array($i->clase, ['office', 'imagen'], true), 422, 'Este archivo no se puede convertir a PDF.');
        $tmp = storage_path('app/private/driver/tmp/'.Str::uuid());
        \Illuminate\Support\Facades\File::ensureDirectoryExists($tmp, 0700);
        try {
            $copia = $tmp.'/'.Str::slug(pathinfo($i->nombre, PATHINFO_FILENAME)) .'.'.$i->ext;
            \Illuminate\Support\Facades\File::copy($this->almacen->absoluta($i->version->ruta), $copia);
            $res = app(MotorPdf::class)->ejecutar($i->clase === 'office' ? 'word_a_pdf' : 'imagenes_a_pdf', [$copia], $tmp.'/salida', ['nombre' => pathinfo($i->nombre, PATHINFO_FILENAME)]);
            $nombre = pathinfo($i->nombre, PATHINFO_FILENAME).'.pdf';
            $datos = $this->almacen->guardarArchivo($tmp.'/salida/'.$res['archivos'][0], $nombre, $r->user());
            $nuevo = $this->almacen->crearArchivo($r->user(), $padre, $nombre, $datos);
        } catch (RuntimeException $e) {
            $this->propagar($e);
            return response()->json(['message' => $e->getMessage()], 422);
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($tmp);
        }

        return response()->json(['item' => $this->presentador()->item($nuevo, $r->user())]);
    }
}
