<?php

namespace App\Http\Controllers\Pos;

use App\Models\{Actividad, ContableMovimiento};
use App\Models\Pos\{PosConfig, PosVenta};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Support\Pais;
use App\Support\PosPaises;
use Illuminate\Http\Request;

class ConfigController extends PosBase
{
    public function editar(Request $request)
    {
        return view('pos.config', $this->comunes($request) + [
            'defectos' => collect(PosPaises::PAISES)->map(fn ($v, $k) => PosPaises::de($k))->all(),
            'paises' => Pais::activos(),
        ]);
    }

    public function actualizar(Request $request)
    {
        $cfg = $this->config($request);
        $this->aplicar($request, $cfg);
        Actividad::registrar('pos_config', $cfg->cyber->nombre);
        return back()->with('mensaje', 'Configuración del punto de venta guardada.');
    }

    /** Cambia solo el tipo de cambio del dólar (desde la caja). */
    public function tasa(Request $request)
    {
        $cfg = $this->config($request);
        $d = $request->validate(['tasa_usd' => ['required', 'numeric', 'min:0.0001', 'max:1000000']], [], ['tasa_usd' => 'tipo de cambio']);
        $cfg->update(['tasa_usd' => round((float) $d['tasa_usd'], 4), 'tasa_usd_en' => now(), 'usd_activo' => true]);
        Actividad::registrar('pos_tasa_usd', $cfg->tasaTxt());

        return response()->json(['ok' => true, 'tasa' => (float) $cfg->tasa_usd, 'texto' => $cfg->tasaTxt()]);
    }

    public function aplicar(Request $request, PosConfig $config): void
    {
        $d = $request->validate([
            'pais' => ['required', 'string', 'size:2'],
            'moneda' => ['required', 'string', 'size:3'],
            'simbolo' => ['required', 'string', 'max:6'],
            'decimales' => ['required', 'integer', 'in:0,2'],
            'locale' => ['nullable', 'string', 'max:10'],
            'impuesto_nombre' => ['required', 'string', 'max:30'],
            'impuesto_tasa' => ['required', 'numeric', 'min:0', 'max:100'],
            'nombre_comercial' => ['nullable', 'string', 'max:120'],
            'razon_social' => ['nullable', 'string', 'max:150'],
            'id_fiscal_tipo' => ['nullable', 'string', 'max:40'],
            'id_fiscal' => ['nullable', 'string', 'max:40'],
            'telefono' => ['nullable', 'string', 'max:40'],
            'whatsapp' => ['nullable', 'string', 'max:40', 'regex:/^[+0-9 ()\-]*$/'],
            'catalogo_slug' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', \Illuminate\Validation\Rule::unique('pos_config', 'catalogo_slug')->ignore($config->id)],
            'catalogo_mensaje' => ['nullable', 'string', 'max:300'],
            'correo' => ['nullable', 'email', 'max:150'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'pie_tiquete' => ['nullable', 'string', 'max:300'],
            'aviso_fiscal' => ['nullable', 'string', 'max:200'],
            'ancho_tiquete' => ['required', 'in:58,80'],
            'prefijo' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-\/]*$/'],
            'siguiente_numero' => ['required', 'integer', 'min:1', 'max:99999999'],
            'metodos' => ['required', 'array'],
            'metodos.*.nombre' => ['required', 'string', 'max:30'],
            'prefijo_nota' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-\/]*$/'],
            'credito_limite' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'tasa_usd' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], ['prefijo.regex' => 'El prefijo solo puede tener letras, números, guion o barra.', 'prefijo_nota.regex' => 'El prefijo solo puede tener letras, números, guion o barra.'], ['impuesto_tasa' => 'tasa', 'siguiente_numero' => 'siguiente número']);

        $metodos = [];
        foreach (PosPaises::metodos() as $m) {
            $metodos[] = ['clave' => $m['clave'], 'nombre' => $d['metodos'][$m['clave']]['nombre'] ?? $m['nombre'], 'activo' => $m['clave'] === 'efectivo' || $request->boolean("metodos.{$m['clave']}.activo")];
        }
        $d['metodos'] = $metodos;
        $d['precios_con_impuesto'] = $request->boolean('precios_con_impuesto');
        $d['usa_impuesto'] = $request->boolean('usa_impuesto');
        $d['credito_activo'] = $request->boolean('credito_activo');
        $d['catalogo_activo'] = $request->boolean('catalogo_activo');
        $d['catalogo_existencias'] = $request->boolean('catalogo_existencias');
        if ($d['catalogo_activo'] && empty($d['catalogo_slug'])) {
            $d['catalogo_slug'] = $config->catalogo_slug ?: self::slugLibre($d['nombre_comercial'] ?? null ?: ($config->nombre_comercial ?: \App\Models\Cyber::find($config->cyber_id)?->nombre));
        } elseif (empty($d['catalogo_slug'])) {
            $d['catalogo_slug'] = $config->catalogo_slug; // apagado: se guarda el enlace para cuando lo vuelva a publicar
        }
        $d['usd_activo'] = $request->has('usd_activo') ? $request->boolean('usd_activo') : ($config->usd_activo ?? true);
        $d['tasa_usd'] = isset($d['tasa_usd']) && (float) $d['tasa_usd'] > 0 ? round((float) $d['tasa_usd'], 4) : null;
        if ((float) $d['tasa_usd'] !== (float) $config->tasa_usd) {
            $d['tasa_usd_en'] = $d['tasa_usd'] ? now() : null;
        }
        $d['prefijo_nota'] = ($d['prefijo_nota'] ?? null) ?: 'NC-';
        $d['prefijo'] = $d['prefijo'] ?? '';
        $d['locale'] = ($d['locale'] ?? null) ?: (PosPaises::PAISES[$d['pais']][6] ?? 'es');
        DB::transaction(function () use ($config, $d) {
            $cfg = PosConfig::query()->whereKey($config->id)->lockForUpdate()->firstOrFail();
            if (($d['moneda'] !== $cfg->moneda || $d['pais'] !== $cfg->pais)
                && (PosVenta::where('cyber_id', $cfg->cyber_id)->exists()
                    || ContableMovimiento::where('cyber_id', $cfg->cyber_id)->exists())) {
                throw ValidationException::withMessages(['moneda' => 'No se puede cambiar país o moneda cuando hay movimientos registrados.']);
            }
            $ultimo = (int) PosVenta::where('cyber_id', $cfg->cyber_id)->max('consecutivo');
            if ($d['siguiente_numero'] <= $ultimo) {
                throw ValidationException::withMessages(['siguiente_numero' => "El último comprobante fue el $ultimo: el siguiente debe ser mayor."]);
            }
            $cfg->update($d);
            $cfg->cyber->update(['pais' => $d['pais']]);
        });
    }

    /** Arma una dirección libre para el catálogo a partir del nombre del negocio. */
    private static function slugLibre(?string $nombre): string
    {
        $base = \Illuminate\Support\Str::limit(\Illuminate\Support\Str::slug((string) $nombre) ?: 'mi-negocio', 50, '');
        $base = rtrim($base, '-') ?: 'mi-negocio';
        $slug = $base;
        while (PosConfig::where('catalogo_slug', $slug)->exists()) {
            $slug = $base.'-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(4));
        }
        return $slug;
    }
}
