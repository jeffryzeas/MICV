<?php

namespace App\Http\Controllers\Pos;

use App\Models\Actividad;
use App\Models\Cyber;
use App\Models\Pos\PosConteo;
use App\Models\Pos\PosProducto;
use App\Services\Pos\Inventario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ConteoController extends PosBase
{
    public function index(Request $r)
    {
        $c = $this->comunes($r);

        return view('pos.conteos', $c + ['conteos' => PosConteo::where('cyber_id', $c['cyberPos']->id)->with('usuario:id,name')->latest()->paginate(20)]);
    }

    public function crear(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:100']);
        $c = $this->comunes($r);
        $productos = PosProducto::where('cyber_id', $c['cyberPos']->id)->where('activo', true)->where('controla_stock', true)
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('nombre', 'like', '%'.$r->input('q').'%')->orWhere('codigo', $r->input('q'))))->orderBy('nombre')->paginate(40)->withQueryString();
        $token = Crypt::encryptString(json_encode(['id' => (string) Str::uuid(), 'cyber' => $c['cyberPos']->id, 'user' => $r->user()->id, 'exp' => now()->addMinutes(30)->timestamp, 'stocks' => $productos->getCollection()->pluck('stock', 'id')->all()], JSON_THROW_ON_ERROR));

        return response()->view('pos.conteo-form', $c + compact('productos', 'token'))->header('Cache-Control', 'private, no-store');
    }

    public function guardar(Request $r)
    {
        $d = $r->validate(['token' => 'required|string|max:16000', 'motivo' => 'required|string|max:120', 'cantidades' => 'required|array|min:1|max:40', 'cantidades.*' => 'nullable|numeric|min:0|max:1000000|decimal:0,2']);
        try {
            $s = json_decode(Crypt::decryptString($d['token']), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['token' => 'El formulario dejó de ser válido. Abra un conteo nuevo.']);
        }
        $cy = $this->cyber($r);
        abort_unless(($s['cyber'] ?? null) === $cy->id && ($s['user'] ?? null) === $r->user()->id, 403);
        abort_unless(Str::isUuid($s['id'] ?? '') && is_array($s['stocks'] ?? null), 422);
        $lineas = array_filter($d['cantidades'], fn ($v) => $v !== null && $v !== '');
        if (! $lineas) {
            throw ValidationException::withMessages(['cantidades' => 'Escriba al menos una cantidad contada.']);
        }
        foreach ($lineas as $id => $n) {
            abort_unless(array_key_exists($id, $s['stocks']), 422);
        }
        $conteo = DB::transaction(function () use ($r, $d, $s, $cy, $lineas) {
            // Serializa reintentos del mismo conteo, sin modificar cajas ni comprobantes.
            Cyber::whereKey($cy->id)->lockForUpdate()->firstOrFail();
            $previo = PosConteo::find($s['id']);
            if ($previo) {
                abort_unless($previo->cyber_id === $cy->id && $previo->user_id === $r->user()->id, 403);

                return $previo;
            }
            if (($s['exp'] ?? 0) < now()->timestamp) {
                throw ValidationException::withMessages(['token' => 'El conteo venció. Abra otro para consultar existencias actuales.']);
            }
            $productos = PosProducto::where('cyber_id', $cy->id)->where('activo', true)->where('controla_stock', true)->whereIn('id', array_keys($lineas))->orderBy('id')->lockForUpdate()->get();
            if ($productos->count() !== count($lineas)) {
                throw ValidationException::withMessages(['cantidades' => 'Un artículo cambió. Abra otro conteo.']);
            }
            $registro = [];
            foreach ($productos as $p) {
                if ((string) $p->stock !== (string) $s['stocks'][$p->id]) {
                    throw ValidationException::withMessages(['cantidades' => 'Cambió la existencia de «'.$p->nombre.'» mientras contaba. No se guardó ningún ajuste. Abra otro conteo.']);
                }
                $antes = (float) $p->stock;
                $contado = round((float) $lineas[$p->id], 2);
                $delta = round($contado - $antes, 2);
                if ($delta !== 0.0) {
                    Inventario::mover($p, $delta, 'ajuste', mb_substr('Conteo '.substr($s['id'], 0, 8).' · '.$d['motivo'], 0, 120), $r->user()->id);
                }
                $registro[] = ['producto_id' => $p->id, 'nombre' => $p->nombre, 'codigo' => $p->codigo, 'antes' => $antes, 'contado' => $contado, 'diferencia' => $delta];
            }
            $conteo = PosConteo::create(['id' => $s['id'], 'cyber_id' => $cy->id, 'user_id' => $r->user()->id, 'motivo' => $d['motivo'], 'lineas' => $registro]);
            Actividad::registrar('pos_conteo', 'Conteo '.substr($conteo->id, 0, 8).' · '.count($registro).' artículos');

            return $conteo;
        });

        return redirect()->route('pos.conteos.index',['cyber' => $cy->id])->with('mensaje','Conteo '.substr($conteo->id,0,8).' registrado. Cada diferencia quedó en el kardex.');
    }
}
