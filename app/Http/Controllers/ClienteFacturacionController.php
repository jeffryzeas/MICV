<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosCuenta;
use App\Models\Pos\PosVenta;
use App\Models\User;
use App\Services\Exportar\Exportar;
use App\Support\Pais;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Clientes de los negocios «solo punto de venta»: datos para facturar y controlar
 * (cédula física o jurídica, contacto, crédito), sin nada de CV.
 */
class ClienteFacturacionController extends Controller
{
    /** ¿Los clientes de este usuario son de facturación? */
    public static function aplica(User $u): bool
    {
        return !$u->esAdmin() && (bool) $u->cyber?->esSoloPos();
    }

    private function cfg(User $u): ?PosConfig
    {
        return $u->cyber ? PosConfig::para($u->cyber) : null;
    }

    /** Clientes con lo que han comprado y lo que deben, en pocas consultas. */
    private function consulta(Request $r)
    {
        $u = $r->user();
        $q = trim((string) $r->query('q'));
        $cy = (int) $u->cyber_id;

        return Cliente::query()->visiblesPara($u)
            // Cada palabra debe aparecer en algún dato (nombre, apellidos, comercial, correo, teléfono o identificación).
            ->when($q !== '', function ($w) use ($q) {
                foreach (preg_split('/\s+/', $q) as $palabra) {
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $palabra).'%';
                    $doc = preg_replace('/[^A-Za-z0-9]/', '', $palabra);
                    $w->where(fn ($x) => $x->where('primer_nombre', 'like', $like)->orWhere('primer_apellido', 'like', $like)->orWhere('segundo_apellido', 'like', $like)
                        ->orWhere('nombre_comercial', 'like', $like)->orWhere('correo', 'like', $like)->orWhere('telefono', 'like', $like)
                        ->when($doc !== '', fn ($y) => $y->orWhere('numero_documento', 'like', '%'.$doc.'%')));
                }
            })
            ->when($r->query('filtro') === 'deben', fn ($w) => $w->whereIn('id', PosCuenta::where('cyber_id', $cy)->where('saldo', '>', 0)->select('cliente_id')))
            ->addSelect(['clientes.*',
                'saldo_pos' => PosCuenta::select('saldo')->whereColumn('cliente_id', 'clientes.id')->where('cyber_id', $cy)->limit(1),
                'compras_pos' => PosVenta::selectRaw('COUNT(*)')->whereColumn('cliente_id', 'clientes.id')->where('cyber_id', $cy)->where('estado', '!=', 'anulada'),
                'total_pos' => PosVenta::selectRaw('COALESCE(SUM(total),0)')->whereColumn('cliente_id', 'clientes.id')->where('cyber_id', $cy)->where('estado', '!=', 'anulada'),
                'ultima_pos' => PosVenta::select('created_at')->whereColumn('cliente_id', 'clientes.id')->where('cyber_id', $cy)->where('estado', '!=', 'anulada')->latest()->limit(1),
            ])
            ->orderByRaw('CASE WHEN primer_nombre IS NULL THEN 1 ELSE 0 END')->orderBy('primer_nombre')->orderBy('primer_apellido');
    }

    public function index(Request $r)
    {
        $u = $r->user();
        $cy = (int) $u->cyber_id;
        $base = Cliente::query()->visiblesPara($u);

        return view('clientes.facturacion.index', [
            'clientes' => $this->consulta($r)->paginate(25)->withQueryString(),
            'q' => trim((string) $r->query('q')), 'filtro' => (string) $r->query('filtro'),
            'cfg' => $this->cfg($u),
            'kpi' => [
                'clientes' => (clone $base)->count(),
                'nuevos' => (clone $base)->where('created_at', '>=', now()->startOfMonth())->count(),
                'deben' => PosCuenta::where('cyber_id', $cy)->where('saldo', '>', 0)->count(),
                'por_cobrar' => (float) PosCuenta::where('cyber_id', $cy)->where('saldo', '>', 0)->sum('saldo'),
            ],
            'puedeEditar' => $u->tienePermiso('clientes.editar'),
        ]);
    }

    public function exportar(Request $r)
    {
        $d = $r->validate(['formato' => 'required|in:pdf,excel']);
        $u = $r->user();
        $lista = $this->consulta($r)->limit(5000)->get();
        $cfg = $this->cfg($u);
        $nombre = 'Clientes-'.now()->format('Ymd');
        if ($d['formato'] === 'pdf') {
            return Exportar::pdf($u->cyber, 'clientes.facturacion.pdf', ['clientes' => $lista, 'cfg' => $cfg, 'q' => trim((string) $r->query('q'))], $nombre, 'Lista de clientes');
        }

        return Exportar::excel($u->cyber, 'Clientes', null, [[
            'nombre' => 'Clientes',
            'columnas' => [
                ['nombre' => 'Cliente', 'ancho' => 32], ['nombre' => 'Tipo', 'ancho' => 11], ['nombre' => 'Identificación', 'ancho' => 18],
                ['nombre' => 'Teléfono', 'ancho' => 16], ['nombre' => 'Correo', 'ancho' => 28], ['nombre' => 'Dirección', 'ancho' => 34, 'ajustar' => true],
                ['nombre' => 'Compras', 'tipo' => 'entero', 'total' => true], ['nombre' => 'Total comprado', 'tipo' => 'decimal', 'total' => true, 'ancho' => 16],
                ['nombre' => 'Saldo por cobrar', 'tipo' => 'decimal', 'total' => true, 'ancho' => 16], ['nombre' => 'Última compra', 'tipo' => 'fecha', 'ancho' => 14],
                ['nombre' => 'Registrado', 'tipo' => 'fecha', 'ancho' => 13],
            ],
            'filas' => $lista->map(fn (Cliente $c) => [
                self::nombre($c), $c->tipo_persona === 'juridica' ? 'Jurídica' : 'Física', $c->documentoFormateado(),
                trim(($c->telefono_codigo_pais ? $c->telefono_codigo_pais.' ' : '').$c->telefono), $c->correo, $c->direccion,
                (int) $c->compras_pos, (float) $c->total_pos, (float) $c->saldo_pos,
                $c->ultima_pos ? substr((string) $c->ultima_pos, 0, 10) : null, $c->created_at?->toDateString(),
            ])->all(),
            'totales' => true,
        ]], $nombre);
    }

    public function create(Request $r)
    {
        abort_unless($r->user()->tienePermiso('clientes.editar'), 403);

        return view('clientes.facturacion.form', $this->datosForm($r, new Cliente(['tipo_persona' => 'fisica', 'pais' => $r->user()->cyber?->pais])));
    }

    public function store(Request $r)
    {
        abort_unless($r->user()->tienePermiso('clientes.editar'), 403);
        $d = $this->validar($r);
        $u = $r->user();
        $cliente = DB::transaction(function () use ($d, $u) {
            $c = Cliente::create($this->campos($d) + ['tipo_ficha' => 'facturacion', 'activo' => true, 'creado_por' => $u->id]);
            if ($u->cyber_id) {
                $c->cybers()->syncWithoutDetaching([$u->cyber_id => ['registrado_por' => $u->id]]);
            }
            $this->guardarCredito($u, $c, $d);

            return $c;
        });
        Actividad::registrar('cliente_crear', "#{$cliente->id} ".self::nombre($cliente));

        if ($r->input('despues') === 'vender' && $u->tienePermiso('pos.vender')) {
            return redirect()->route('pos.vender', ['cliente' => $cliente->id])->with('mensaje', 'Cliente registrado. Ya puede venderle.');
        }

        return redirect()->route('clientes.show', $cliente)->with('mensaje', 'Cliente registrado.');
    }

    public function show(Request $r, Cliente $cliente)
    {
        $u = $r->user();
        $cy = (int) $u->cyber_id;
        $cuenta = PosCuenta::where('cyber_id', $cy)->where('cliente_id', $cliente->id)->first();
        $ventas = PosVenta::where('cyber_id', $cy)->where('cliente_id', $cliente->id)->latest()->limit(15)->get();
        $validas = PosVenta::where('cyber_id', $cy)->where('cliente_id', $cliente->id)->where('estado', '!=', 'anulada');

        return view('clientes.facturacion.show', [
            'cliente' => $cliente, 'cfg' => $this->cfg($u), 'cuenta' => $cuenta, 'ventas' => $ventas,
            'resumen' => ['compras' => (clone $validas)->count(), 'total' => (float) (clone $validas)->sum('total'),
                'promedio' => (float) (clone $validas)->avg('total'), 'primera' => (clone $validas)->min('created_at'), 'ultima' => (clone $validas)->max('created_at')],
            'movimientos' => $cuenta ? $cuenta->movimientos()->latest()->limit(8)->get() : collect(),
            'puedeEditar' => $u->tienePermiso('clientes.editar'),
        ]);
    }

    public function edit(Request $r, Cliente $cliente)
    {
        abort_unless($r->user()->tienePermiso('clientes.editar'), 403);

        return view('clientes.facturacion.form', $this->datosForm($r, $cliente));
    }

    public function update(Request $r, Cliente $cliente)
    {
        abort_unless($r->user()->tienePermiso('clientes.editar'), 403);
        $d = $this->validar($r, $cliente);
        DB::transaction(function () use ($d, $cliente, $r) {
            $cliente->update($this->campos($d) + ['tipo_ficha' => 'facturacion']);
            $this->guardarCredito($r->user(), $cliente, $d);
        });
        Actividad::registrar('cliente_editar', "#{$cliente->id} ".self::nombre($cliente));

        return redirect()->route('clientes.show', $cliente)->with('mensaje', 'Cambios guardados.');
    }

    /** Nombre para mostrar: razón social (jurídica) o nombre y apellidos (física). */
    public static function nombre(Cliente $c): string
    {
        return $c->nombreCompleto() ?: ($c->nombre_comercial ?: 'Cliente #'.$c->id);
    }

    /** Tipos de identificación: los del país del negocio + cédula jurídica + otro. */
    public static function documentos(?string $pais): array
    {
        return Pais::de($pais ?: 'CR')['documentos'] + ['juridica' => 'Cédula jurídica / ID fiscal', 'otro' => 'Otro'];
    }

    private function datosForm(Request $r, Cliente $c): array
    {
        $u = $r->user();
        $cuenta = $c->exists && $u->cyber_id ? PosCuenta::where('cyber_id', $u->cyber_id)->where('cliente_id', $c->id)->first() : null;
        $pais = $u->cyber?->pais ?: 'CR';

        return ['cliente' => $c, 'documentos' => self::documentos($pais), 'codigoPais' => Pais::de($pais)['telefono'] ?? '+506',
            'cuenta' => $cuenta, 'cfg' => $this->cfg($u), 'puedeCredito' => $u->tienePermiso('pos.credito')];
    }

    private function validar(Request $r, ?Cliente $c = null): array
    {
        $juridica = $r->input('tipo_persona') === 'juridica';

        return $r->validate([
            'tipo_persona' => 'required|in:fisica,juridica',
            'primer_nombre' => 'required|string|max:150',
            'primer_apellido' => [$juridica ? 'nullable' : 'nullable', 'string', 'max:80'],
            'segundo_apellido' => 'nullable|string|max:80',
            'nombre_comercial' => 'nullable|string|max:150',
            'contacto_nombre' => 'nullable|string|max:150',
            'tipo_documento' => ['nullable', Rule::in(array_keys(self::documentos($r->user()->cyber?->pais)))],
            'numero_documento' => 'nullable|string|max:30',
            'telefono_codigo_pais' => 'nullable|string|max:6',
            'telefono' => 'nullable|string|max:30',
            'telefono_whatsapp' => 'nullable|boolean',
            'correo' => 'nullable|email:rfc|max:150',
            'direccion' => 'nullable|string|max:300',
            'notas' => 'nullable|string|max:1000',
            'credito_limite' => 'nullable|numeric|min:0|max:999999999',
        ], [
            'primer_nombre.required' => $juridica ? 'Escriba la razón social.' : 'Escriba el nombre del cliente.',
            'correo.email' => 'El correo no es válido.',
        ]);
    }

    private function campos(array $d): array
    {
        $juridica = $d['tipo_persona'] === 'juridica';

        return [
            'tipo_persona' => $d['tipo_persona'],
            'primer_nombre' => trim($d['primer_nombre']),
            'primer_apellido' => $juridica ? null : (trim((string) ($d['primer_apellido'] ?? '')) ?: null),
            'segundo_apellido' => $juridica ? null : (trim((string) ($d['segundo_apellido'] ?? '')) ?: null),
            'nombre_comercial' => trim((string) ($d['nombre_comercial'] ?? '')) ?: null,
            'contacto_nombre' => $juridica ? (trim((string) ($d['contacto_nombre'] ?? '')) ?: null) : null,
            'tipo_documento' => $d['tipo_documento'] ?? null,
            'numero_documento' => ($n = preg_replace('/[^A-Za-z0-9]/', '', (string) ($d['numero_documento'] ?? ''))) !== '' ? strtoupper($n) : null,
            'telefono_codigo_pais' => $d['telefono_codigo_pais'] ?? null,
            'telefono' => trim((string) ($d['telefono'] ?? '')) ?: null,
            'telefono_whatsapp' => (bool) ($d['telefono_whatsapp'] ?? false),
            'correo' => ($m = mb_strtolower(trim((string) ($d['correo'] ?? '')))) !== '' ? $m : null,
            'direccion' => trim((string) ($d['direccion'] ?? '')) ?: null,
            'notas' => trim((string) ($d['notas'] ?? '')) ?: null,
        ];
    }

    /** Límite de crédito (cuenta por cobrar) si el negocio fía y el usuario puede darlo. */
    private function guardarCredito(User $u, Cliente $c, array $d): void
    {
        if (!$u->cyber_id || !$u->tienePermiso('pos.credito') || !array_key_exists('credito_limite', $d)) {
            return;
        }
        $limite = $d['credito_limite'] !== null && $d['credito_limite'] !== '' ? (float) $d['credito_limite'] : null;
        $cuenta = PosCuenta::where('cyber_id', $u->cyber_id)->where('cliente_id', $c->id)->first();
        if ($cuenta) {
            $cuenta->update(['limite' => $limite]);
        } elseif ($limite !== null) {
            PosCuenta::create(['cyber_id' => $u->cyber_id, 'cliente_id' => $c->id, 'saldo' => 0, 'limite' => $limite, 'activo' => true]);
        }
    }

    /** Para el selector del punto de venta (búsqueda rápida). */
    public static function paraBuscar(Collection $c): array
    {
        return $c->map(fn (Cliente $x) => ['id' => $x->id, 'texto' => self::nombre($x).($x->numero_documento ? ' · '.$x->documentoFormateado() : '')])->all();
    }
}
