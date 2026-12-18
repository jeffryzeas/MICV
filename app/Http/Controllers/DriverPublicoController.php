<?php

namespace App\Http\Controllers;

use App\Models\Driver\Enlace;
use App\Models\Driver\Item;
use App\Services\Driver\Acceso;
use App\Services\Driver\Almacen;
use App\Services\Driver\Entrega;
use App\Services\Driver\Presentador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RuntimeException;

/** Páginas públicas de los enlaces del Driver (/d/{token}). */
class DriverPublicoController extends Controller
{
    public function __construct(private Almacen $almacen, private Entrega $entrega) {}

    private function enlace(string $token): Enlace
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token), 404);
        $e = Enlace::where('token', $token)->with('item')->first();
        abort_unless($e, 404);

        return $e;
    }

    private function desbloqueado(Request $r, Enlace $e): bool
    {
        return !$e->clave || in_array($e->id, (array) $r->session()->get('driver_enlaces', []), true);
    }

    /** El elemento pedido debe ser el del enlace o estar dentro de él. */
    private function dentro(Enlace $e, ?string $uuid): Item
    {
        if (!$uuid || $uuid === $e->item->uuid) {
            return $e->item;
        }
        abort_unless(Str::isUuid($uuid), 404);
        $i = Item::vivos()->where('uuid', $uuid)->first();
        abort_unless($i && in_array($e->item_id, $i->ancestrosIds(), true), 404);

        return $i;
    }

    private function vistaError(Enlace $e, string $motivo)
    {
        return response()->view('driver.publico-error', ['motivo' => $motivo], 410);
    }

    public function mostrar(Request $r, string $token)
    {
        $e = $this->enlace($token);
        if ($p = $e->problema()) {
            return $this->vistaError($e, $p);
        }
        if (!$this->desbloqueado($r, $e)) {
            return response()->view('driver.publico-clave', ['enlace' => $e, 'error' => null]);
        }
        $visto = (array) $r->session()->get('driver_vistos', []);
        if (!in_array($e->id, $visto, true)) {
            $e->increment('visitas');
            $e->forceFill(['ultimo_acceso' => now()])->saveQuietly();
            $r->session()->put('driver_vistos', array_slice(array_merge($visto, [$e->id]), -200));
            $this->almacen->evento($e->item, null, 'enlace_visita', $e->etiqueta, $e->id);
        }
        $p = Presentador::publico(app(Acceso::class), $token);
        $nivel = ['rol' => 'ver', 'descargar' => $e->descargar && !$e->agotado()];

        return view('driver.publico', [
            'enlace' => $e,
            'arranque' => [
                'token' => $token,
                'base' => route('driver.publico', $token),
                'raiz' => $p->item($e->item, null, $nivel),
                'descargar' => $nivel['descargar'],
                'agotado' => $e->agotado(),
                'vence' => $e->vence_en?->toIso8601String(),
            ],
        ]);
    }

    public function clave(Request $r, string $token)
    {
        $e = $this->enlace($token);
        if ($p = $e->problema()) {
            return $this->vistaError($e, $p);
        }
        $llave = 'driver-clave:'.$e->id.':'.$r->ip();
        if (RateLimiter::tooManyAttempts($llave, 8)) {
            return response()->view('driver.publico-clave', ['enlace' => $e, 'error' => 'Demasiados intentos. Espere '.ceil(RateLimiter::availableIn($llave) / 60).' minuto(s).'], 429);
        }
        if (!$e->clave || !Hash::check((string) $r->input('clave'), $e->clave)) {
            RateLimiter::hit($llave, 600);

            return response()->view('driver.publico-clave', ['enlace' => $e, 'error' => 'La contraseña no es correcta.'], 422);
        }
        RateLimiter::clear($llave);
        $r->session()->put('driver_enlaces', array_slice(array_merge((array) $r->session()->get('driver_enlaces', []), [$e->id]), -100));
        $r->session()->regenerateToken();

        return redirect()->route('driver.publico', $token);
    }

    public function listar(Request $r, string $token)
    {
        $e = $this->enlace($token);
        abort_if($e->problema() || !$this->desbloqueado($r, $e), 403);
        $c = $this->dentro($e, $r->query('carpeta'));
        abort_unless($c->esCarpeta(), 422);
        $p = Presentador::publico(app(Acceso::class), $token);
        $nivel = ['rol' => 'ver', 'descargar' => $e->descargar && !$e->agotado()];
        $ruta = [];
        $dentro = false;
        foreach ($c->ruta() as $x) {
            $dentro = $dentro || $x->id === $e->item_id;
            if ($dentro) {
                $ruta[] = ['id' => $x->uuid, 'nombre' => $x->nombre];
            }
        }

        return response()->json([
            'carpeta' => $p->item($c, null, $nivel), 'ruta' => $ruta,
            'items' => $c->hijos()->vivos()->get()->map(fn ($i) => $p->item($i, null, $nivel))->values(),
        ]);
    }

    public function archivo(Request $r, string $token, string $item, string $accion)
    {
        $e = $this->enlace($token);
        abort_if($e->problema() || !$this->desbloqueado($r, $e), 403, 'El enlace no está disponible.');
        $i = $this->dentro($e, $item);
        abort_if($i->esCarpeta(), 404);
        switch ($accion) {
            case 'descargar':
                abort_unless($e->descargar, 403, 'Este enlace no permite descargar.');
                abort_if($e->agotado(), 410, 'Este enlace llegó al máximo de descargas.');
                $e->increment('descargas');
                $this->almacen->evento($i, null, 'enlace_descarga', $e->etiqueta, $e->id);

                return $this->entrega->descargar($i);
            case 'ver':
                abort_unless($e->descargar || in_array($i->clase, ['imagen', 'video', 'audio'], true), 403, 'Este archivo solo se puede ver en la vista previa.');

                return in_array($i->clase, ['video', 'audio'], true) ? DriverController::rangoCorto($r, $this->entrega->ver($i)) : $this->entrega->ver($i);
            case 'medio':
                return DriverController::rangoCorto($r, $this->entrega->medio($i));
            case 'hls':
                return $this->entrega->pedacito($i, (string) $r->query('n', 'lista'), fn (string $n) => route('driver.publico.archivo', ['token' => $token, 'item' => $i->uuid, 'accion' => 'hls', 'n' => $n, 'v' => $i->version_id]));
            case 'mini': case 'previa': case 'sprite':
                return $this->entrega->derivado($i, $accion);
            case 'pagina':
                return $this->entrega->pagina($i, (int) $r->query('n'), (int) $r->query('ancho', 1200));
            case 'texto':
                return response()->json($this->entrega->texto($i));
        }
        abort(404);
    }

    public function zip(Request $r, string $token)
    {
        $e = $this->enlace($token);
        abort_if($e->problema() || !$this->desbloqueado($r, $e), 403);
        abort_unless($e->descargar && !$e->agotado(), 403, 'Este enlace no permite descargar.');
        $c = $this->dentro($e, $r->query('carpeta'));
        try {
            $ruta = $this->almacen->zip([$c], fn () => true);
        } catch (RuntimeException $ex) {
            if ($ex instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $ex;
            }
            abort(422, $ex->getMessage());
        }
        $e->increment('descargas');
        $this->almacen->evento($c, null, 'enlace_descarga', 'Carpeta completa en ZIP', $e->id);

        return $this->entrega->zip($ruta, $c->nombre.'.zip');
    }
}
