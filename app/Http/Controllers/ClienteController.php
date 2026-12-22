<?php

namespace App\Http\Controllers;

use App\Models\{Actividad, AutoservicioSolicitud};
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\Cyber;
use App\Services\ClienteGuardar;
use App\Support\Archivos;
use App\Support\ClientesFiltro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClienteController extends Controller
{
    /** Relaciones que la lista necesita para no hacer una consulta por fila. */
    public const AVANCE = ['estudios', 'experiencias', 'idiomas', 'habilidades', 'referencias'];

    public function index(Request $request)
    {
        if (ClienteFacturacionController::aplica($request->user())) {
            return app(ClienteFacturacionController::class)->index($request);
        }
        $u = $request->user();
        $filtro = ClientesFiltro::desde($request);
        $cybers = $u->esAdmin() ? Cyber::orderBy('nombre')->get(['id', 'nombre']) : collect();
        $base = $filtro->base();
        $consulta = $filtro->consulta()->with(['cybers:id,nombre', 'usuario'])->withExists(self::AVANCE);
        $clientes = $consulta->paginate((int) $filtro->f['por_pagina'])->appends($filtro->parametros());

        // Totales del alcance de esta persona (sin los demás filtros). Una sola consulta.
        $t = (clone $base)->reorder()->selectRaw('COUNT(*) total,
            SUM(CASE WHEN sexo = ? THEN 1 ELSE 0 END) hombres,
            SUM(CASE WHEN sexo = ? THEN 1 ELSE 0 END) mujeres,
            SUM(CASE WHEN user_id IS NOT NULL THEN 1 ELSE 0 END) con_cuenta,
            SUM(CASE WHEN foto IS NULL OR foto = ? THEN 1 ELSE 0 END) sin_foto,
            SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) nuevos', ['M', 'F', '', now()->startOfMonth()])->first();

        return view('clientes.index', [
            'clientes' => $clientes,
            'f' => $filtro->f,
            'filtro' => $filtro,
            'activos' => $filtro->activos($cybers),
            'totales' => array_map('intval', $t?->only(['total', 'hombres', 'mujeres', 'con_cuenta', 'sin_foto', 'nuevos']) ?? []),
            'cybers' => $cybers,
            'puedeEditar' => $u->tienePermiso('clientes.editar'),
            'puedeEliminar' => $u->esAdmin(),
        ]);
    }

    public function exportar(Request $request)
    {
        if (ClienteFacturacionController::aplica($request->user())) {
            return app(ClienteFacturacionController::class)->exportar($request);
        }
        abort_unless($request->user()->esAdmin() || ($request->user()->esCyber() && $request->user()->tienePermiso('clientes.ver')), 403);
        $request->validate(['formato' => 'required|in:pdf,excel']);

        return $this->exportarResultado($request, ClientesFiltro::desde($request)->consulta()->with('cybers'));
    }

    /**
     * Acciones en lote sobre los seleccionados (o sobre todos los resultados del filtro).
     * Cada cambio respeta lo que esta persona puede ver; el negocio solo lo cambia el administrador.
     */
    public function lote(Request $request)
    {
        $u = $request->user();
        $d = $request->validate([
            'accion' => 'required|in:activar,mantenimiento,negocio_asignar,negocio_quitar,eliminar',
            'ids' => 'required_without:todos|array|max:1000',
            'ids.*' => 'integer',
            'todos' => 'nullable|boolean',
            'cyber_destino' => 'required_if:accion,negocio_asignar,negocio_quitar|nullable|integer|exists:cybers,id',
            'confirmar' => 'required_if:accion,eliminar|nullable|in:ELIMINAR',
        ], ['confirmar.*' => 'Escriba ELIMINAR para confirmar.']);
        $acc = $d['accion'];
        abort_unless(match ($acc) {
            'activar', 'mantenimiento' => $u->tienePermiso('clientes.editar'),
            default => $u->esAdmin(),
        }, 403);
        $filtro = new ClientesFiltro($u, $request->boolean('todos') ? $request->except(['ids']) : ['ids' => $d['ids'] ?? []]);
        $consulta = $filtro->consulta();
        $n = (clone $consulta)->count();
        abort_if($n === 0, 422, 'No hay clientes seleccionados.');
        abort_if($n > 1000, 422, 'Son demasiados a la vez (máximo 1,000). Use filtros para dividirlos.');
        abort_if($acc === 'eliminar' && $n > 100, 422, 'Por seguridad, se eliminan como máximo 100 a la vez.');
        $ids = (clone $consulta)->reorder()->pluck('clientes.id');
        $nombreCyber = isset($d['cyber_destino']) ? Cyber::find($d['cyber_destino'])?->nombre : null;
        DB::transaction(function () use ($acc, $ids, $d) {
            foreach ($ids->chunk(200) as $parte) {
                match ($acc) {
                    'activar' => Cliente::whereIn('id', $parte)->update(['activo' => true, 'updated_at' => now()]),
                    'mantenimiento' => Cliente::whereIn('id', $parte)->update(['activo' => false, 'updated_at' => now()]),
                    'negocio_asignar' => Cliente::whereIn('id', $parte)->get()->each(fn ($c) => $c->cybers()->syncWithoutDetaching([$d['cyber_destino']])),
                    'negocio_quitar' => Cliente::whereIn('id', $parte)->get()->each(fn ($c) => $c->cybers()->detach($d['cyber_destino'])),
                    'eliminar' => Cliente::whereIn('id', $parte)->get()->each(fn ($c) => \App\Services\Cuenta::borrarTodo($c)),
                };
            }
        });
        Actividad::registrar('clientes_lote_'.$acc, $ids->count().' clientes'.($nombreCyber ? ' · '.$nombreCyber : ''));
        $msg = match ($acc) {
            'activar' => 'quedaron activos',
            'mantenimiento' => 'quedaron en mantenimiento',
            'negocio_asignar' => 'se asignaron a '.$nombreCyber,
            'negocio_quitar' => 'se quitaron de '.$nombreCyber,
            'eliminar' => 'se eliminaron con todos sus datos',
        };

        return back()->with('mensaje', ($ids->count() === 1 ? '1 cliente ' : $ids->count().' clientes ').$msg.'.');
    }

    private function exportarResultado(Request $request, $consulta)
    {
        abort_if((clone $consulta)->count() > 5000, 422, 'Use los filtros para exportar hasta 5,000 clientes por archivo.');
        $u = $request->user();
        $cfg = Configuracion::actualSegura();
        $marca = $u->esAdmin() ? $cfg : $u->cyber;
        $negocio = $u->esAdmin() ? ($cfg?->nombre_negocio ?: 'Mi CV') : ($marca?->nombre ?: 'Mi CV');
        $logo = Archivos::dataUri($marca?->logo);
        $clientes = $consulta->get();
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($request->input('formato') === 'pdf') {
            $orientacion = \App\Support\Exportacion::orientacion($request, 7);
            $html = view('exports.clientes', compact('clientes', 'negocio', 'logo', 'orientacion'))->render();
            return response(app(\App\Services\ReportePdf::class)->generar($html), 200, $headers + ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="Clientes.pdf"']);
        }
        $datos = ['negocio' => $negocio, 'logo' => $logo, 'orientacion' => \App\Support\Exportacion::orientacion($request,7), 'generado' => now()->format('d/m/Y H:i'), 'clientes' => $clientes->map(fn ($c) => [$c->nombreCompleto(), $c->documentoFormateado(), $c->telefono, $c->correo, $c->datosPais()['nombre'], $c->nacionalidad, $c->residenciaLegible()])->all()];
        $dir = storage_path('app/tmp-excel');
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $salida = $dir.'/'.\Illuminate\Support\Str::random(24).'.xlsx';
        try {
            \App\Services\Nodo::correr(resource_path('reports/clientes-excel.cjs'), [$salida], 120, json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $bin = file_get_contents($salida);
        } finally { @unlink($salida); }
        return response($bin, 200, $headers + ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="Clientes.xlsx"']);
    }

    public function create(Request $request)
    {
        if (ClienteFacturacionController::aplica($request->user())) {
            return app(ClienteFacturacionController::class)->create($request);
        }
        $u = $request->user();
        if (!$u->esAdmin() && !$u->cyber_id) {
            return redirect()->route('dashboard')->withErrors(['general' => 'Su usuario no tiene un Cyber asignado. Hable con el administrador.']);
        }

        // Atender un turno del autoservicio: el formulario se abre lleno con lo que la persona escribió.
        $solicitud = null;
        if ($request->filled('autoservicio')) {
            abort_unless($u->tienePermiso('autoservicio'), 403);
            $solicitud = AutoservicioSolicitud::query()->de($u)->where('estado', 'pendiente')
                ->find($request->integer('autoservicio'));
            abort_unless($solicitud, 409, 'El turno ya no está pendiente en este negocio.');
            if ((int) $request->session()->getOldInput('autoservicio_id') !== $solicitud->id) {
                $request->session()->now('_old_input', [
                    'autoservicio_id' => $solicitud->id,
                    'cyber_id' => $solicitud->cyber_id,
                ] + $solicitud->datos);
            }
        }

        $solicitudEnlace = null;
        if ($request->filled('solicitud_cv')) {
            abort_unless($u->tienePermiso('autoservicio'), 403);
            $solicitudEnlace = \App\Models\CvSolicitud::de($u)->findOrFail($request->query('solicitud_cv'));
            abort_unless($solicitudEnlace->recibido_en && !$solicitudEnlace->atendida_en && !$solicitudEnlace->descartada_en, 409, 'La solicitud ya fue atendida.');
            if ($request->session()->getOldInput('solicitud_cv_id') !== $solicitudEnlace->id) {
                $request->session()->now('_old_input', ['solicitud_cv_id'=>$solicitudEnlace->id,'cyber_id'=>$solicitudEnlace->cyber_id] + $solicitudEnlace->datos);
            }
        }

        // CV importado (PDF o imagen) al que le faltaban datos: el formulario se abre lleno.
        $importacion = null;
        if ($request->filled('importacion')) {
            abort_unless($u->esAdmin() || $u->tienePermiso('clientes.editar'), 403);
            $importacion = \App\Models\CvImportacion::de($u)->findOrFail($request->query('importacion'));
            abort_unless($importacion->pendiente(), 409, 'Este CV ya fue revisado.');
            if ($request->session()->getOldInput('importacion_id') !== $importacion->id) {
                $request->session()->now('_old_input', ['importacion_id' => $importacion->id] + ($importacion->datos ?? []));
            }
        }

        return view('clientes.create', [
            'importacion'  => $importacion,
            'solicitud'    => $solicitud,
            'solicitudEnlace' => $solicitudEnlace,
            'clienteNuevo' => new Cliente(),
            'cybers'       => $u->esAdmin() ? Cyber::where('activo', true)->orderBy('nombre')->get() : collect(),
        ]);
    }

    public function store(Request $request, ClienteGuardar $guardar)
    {
        if (ClienteFacturacionController::aplica($request->user())) {
            return app(ClienteFacturacionController::class)->store($request);
        }
        $request->validate(['autoservicio_id' => 'nullable|integer|min:1', 'solicitud_cv_id'=>'nullable|uuid', 'importacion_id'=>'nullable|uuid']);
        $enlace = $request->input('solicitud_cv_id');
        $importacionId = $request->input('importacion_id');
        $turno = $request->integer('autoservicio_id');
        $user = $request->user();
        abort_if(($turno || $enlace) && !$user->tienePermiso('autoservicio'), 403);
        abort_if($turno && $enlace, 422);

        $r = DB::transaction(function () use ($request, $guardar, $turno, $user, $enlace, $importacionId) {
            $solicitud = $turno
                ? AutoservicioSolicitud::bloquearPendiente($turno, $user)
                : null;
            if ($solicitud && $user->esAdmin()) {
                $request->merge(['cyber_id' => $solicitud->cyber_id]);
            }
            $entrada = $enlace ? \App\Models\CvSolicitud::bloquearPendiente($enlace,$user) : null;
            if ($entrada) $request->merge(['cyber_id'=>$entrada->cyber_id]);
            $importacion = $importacionId ? \App\Models\CvImportacion::de($user)->whereKey($importacionId)->where('estado', 'revisar')->whereNull('atendida_en')->lockForUpdate()->first() : null;
            $resultado = $guardar->registrar($request);
            $cliente = $resultado['cliente'];
            if ($importacion) {
                // La foto sacada del PDF pasa al cliente si no se subió otra.
                if ($importacion->foto && !$request->hasFile('foto') && !$cliente->foto) {
                    $cliente->update(['foto' => $importacion->foto]);
                } elseif ($importacion->foto) {
                    $sobra = $importacion->foto;
                    DB::afterCommit(fn () => \App\Support\Archivos::borrar($sobra));
                }
                $importacion->update(['estado' => 'creado', 'cliente_id' => $cliente->id, 'atendida_en' => now(), 'datos' => null, 'foto' => null, 'nombre' => $cliente->nombreCompleto()]);
            }
            $solicitud?->resolver($user, $cliente);
            if ($entrada) {
                $cliente->update(['cv_preferencias'=>['diseno'=>$entrada->diseno,'paleta'=>$entrada->paleta,'idioma'=>$entrada->idioma]]);
                if ($entrada->foto && !$request->hasFile('foto')) {
                    $cliente->update(['foto'=>$entrada->foto]);
                } elseif ($entrada->foto) {
                    $fotoRecibida = $entrada->foto;
                    DB::afterCommit(fn()=>\App\Support\Archivos::borrar($fotoRecibida));
                }
                $entrada->update(['cliente_id'=>$cliente->id,'atendida_por'=>$user->id,'atendida_en'=>now(),'datos'=>null,'foto'=>null]);
                $request->session()->flash('cv_solicitud_opciones', ['diseno'=>$entrada->diseno,'paleta'=>$entrada->paleta,'idioma'=>$entrada->idioma]);
            }
            return $resultado;
        });
        $c = $r['cliente'];
        Actividad::registrar($r['ya_existia'] ? 'cliente_vincular' : 'cliente_crear', "#{$c->id} {$c->nombreCompleto()}");

        $msg = $r['ya_existia']
            ? 'Esta persona ya estaba en el sistema: se actualizaron sus datos y ahora aparece en su lista.'
            : 'Cliente registrado correctamente. Ya puede generar su CV.';

        return redirect()->route('clientes.show', $c)->with('mensaje', $msg);
    }

    public function show(Request $request, Cliente $cliente)
    {
        $this->autorizar($request, $cliente);
        if (ClienteFacturacionController::aplica($request->user())) {
            return app(ClienteFacturacionController::class)->show($request, $cliente);
        }
        if ($cliente->esEmpresa()) { // empresas: solo las ve su negocio, en su POS
            return redirect()->route('clientes.index')->with('error', 'Las empresas son clientes de facturación de su negocio; no se manejan en MiCV.');
        }
        $cliente->load(['estudios', 'experiencias', 'idiomas', 'habilidades', 'referencias', 'creador', 'cybers', 'usuario']);
        $cfg = Configuracion::actual();
        $u = $request->user();
        $cuenta = $cliente->usuario && $cliente->usuario->esCliente() ? $cliente->usuario : null;
        // Historial de esta ficha: lo que se hizo con ella (sin mostrar la IP).
        $historial = Actividad::with('usuario:id,usuario,name')
            ->where(fn ($q) => $q->where('detalle', '#'.$cliente->id)->orWhere('detalle', 'like', '#'.$cliente->id.' %'))
            ->latest('created_at')->latest('id')->limit(40)->get();

        return view('clientes.show', [
            'cliente' => $cliente,
            'cv'      => $cfg->cv(),
            'paletas' => Configuracion::PALETAS_PRO,
            'cuenta' => $cuenta,
            'sesiones' => $cuenta ? ClienteCuentaController::sesiones($cuenta) : null,
            'historial' => $historial,
            'puedeCuenta' => $u->esAdmin() || ($u->esEncargado() && $u->tienePermiso('clientes.acceso')),
        ]);
    }

    public function edit(Request $request, Cliente $cliente)
    {
        abort_unless($request->user()->tienePermiso("clientes.editar"),403);
        $this->autorizar($request, $cliente);
        if (ClienteFacturacionController::aplica($request->user())) {
            return app(ClienteFacturacionController::class)->edit($request, $cliente);
        }
        if ($cliente->esEmpresa()) { // empresas: solo las ve su negocio, en su POS
            return redirect()->route('clientes.index')->with('error', 'Las empresas son clientes de facturación de su negocio; no se manejan en MiCV.');
        }
        $cliente->load(['estudios', 'experiencias', 'idiomas', 'habilidades', 'referencias', 'cybers']);

        return view('clientes.edit', [
            'cliente' => $cliente,
            'cybers'  => $request->user()->esAdmin() ? Cyber::orderBy('nombre')->get() : collect(),
        ]);
    }

    public function update(Request $request, Cliente $cliente, ClienteGuardar $guardar)
    {
        abort_unless($request->user()->tienePermiso("clientes.editar"),403);
        $this->autorizar($request, $cliente);
        if (ClienteFacturacionController::aplica($request->user())) {
            return app(ClienteFacturacionController::class)->update($request, $cliente);
        }
        if ($cliente->esEmpresa()) { // empresas: solo las ve su negocio, en su POS
            return redirect()->route('clientes.index')->with('error', 'Las empresas son clientes de facturación de su negocio; no se manejan en MiCV.');
        }
        $guardar->actualizar($request, $cliente);
        Actividad::registrar('cliente_editar', "#{$cliente->id} {$cliente->nombreCompleto()}");

        return redirect()->route('clientes.show', $cliente)->with('mensaje', 'Cambios guardados.');
    }

    public function destroy(Request $request, Cliente $cliente)
    {
        $u = $request->user();

        abort_unless($u->esAdmin(), 403, 'Solo el administrador puede eliminar clientes.');

        $nombre = $cliente->nombreCompleto();
        $teniaCuenta = (bool) $cliente->user_id;
        \App\Services\Cuenta::borrarTodo($cliente);
        Actividad::registrar('cliente_eliminar', '#' . $cliente->id); // sin datos personales

        return redirect()->route('clientes.index')->with('mensaje', "Se eliminó a $nombre" . ($teniaCuenta ? ' y su usuario del sistema' : '') . '. No quedó ningún dato suyo.');
    }

    protected function autorizar(Request $request, Cliente $cliente): void
    {
        abort_unless($cliente->esVisiblePara($request->user()), 403, 'Esta persona no pertenece a su Cyber.');
    }
}
