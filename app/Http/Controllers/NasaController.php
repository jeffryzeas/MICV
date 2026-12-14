<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Configuracion;
use App\Models\NasaFavorito;
use App\Services\Nasa\Apod;
use App\Services\Nasa\Asteroides;
use App\Services\Nasa\Biblioteca;
use App\Services\Nasa\Cliente;
use App\Services\Nasa\ClimaEspacial;
use App\Services\Nasa\Exoplanetas;
use App\Services\Nasa\Tierra;
use App\Support\ModuloNasa;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Módulo NASA: páginas y una API interna (JSON) que usan las pantallas. */
class NasaController extends Controller
{
    private function vista(string $seccion, array $datos = [])
    {
        return view('nasa.'.$seccion, $datos + [
            'seccion' => $seccion,
            'secciones' => ModuloNasa::SECCIONES,
            'demo' => Cliente::usaDemo(),
            'limite' => Cliente::limite(),
        ]);
    }

    public function index()
    {
        return $this->vista('index');
    }

    public function apod()
    {
        return $this->vista('apod', ['primera' => Apod::PRIMERA]);
    }

    public function asteroides()
    {
        return $this->vista('asteroides');
    }

    public function tierra()
    {
        return $this->vista('tierra', ['capas' => Tierra::capas(), 'categorias' => Tierra::CATEGORIAS]);
    }

    public function clima()
    {
        return $this->vista('clima', ['tipos' => ClimaEspacial::TIPOS]);
    }

    public function biblioteca()
    {
        return $this->vista('biblioteca', ['sugerencias' => Biblioteca::SUGERENCIAS]);
    }

    public function exoplanetas()
    {
        return $this->vista('exoplanetas', ['metodos' => Exoplanetas::METODOS, 'ordenes' => Exoplanetas::ORDENES]);
    }

    public function favoritos(Request $r)
    {
        return $this->vista('favoritos', ['favoritos' => NasaFavorito::where('user_id', $r->user()->id)->latest()->get()]);
    }

    // ───────── API interna (JSON)

    /** Ejecuta una consulta y responde JSON; los errores de la NASA llegan como mensaje claro. */
    private function responder(callable $f)
    {
        try {
            return response()->json(['ok' => true] + $f())->header('Cache-Control', 'private, max-age=60');
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 424); // 424: falló la NASA (no este sistema)
        }
    }

    private function fecha(?string $f, ?Carbon $porDefecto = null, ?Carbon $min = null): Carbon
    {
        if ($f && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            try {
                $d = Carbon::createFromFormat('Y-m-d', $f)->startOfDay();
                if ($d->lte(now()->addDays(366)) && (!$min || $d->gte($min))) {
                    return $d;
                }
            } catch (\Throwable) {
            }
        }

        return $porDefecto ?? now()->startOfDay();
    }

    public function apiApod(Request $r)
    {
        $modo = (string) $r->query('modo', 'hoy');

        return $this->responder(function () use ($r, $modo) {
            return match ($modo) {
                'fecha' => Apod::fecha(Apod::fechaValida($r->query('fecha')) ?? throw new RuntimeException('Elija una fecha entre el 16/06/1995 y hoy.')),
                'azar' => Apod::azar(),
                'lista' => Apod::pagina((int) $r->query('pagina', 1), (int) $r->query('cantidad', 12)),
                'rango' => (function () use ($r) {
                    $d = Apod::fechaValida($r->query('desde'));
                    $h = Apod::fechaValida($r->query('hasta'));
                    if (!$d || !$h || $d->gt($h)) {
                        throw new RuntimeException('Revise el rango de fechas.');
                    }

                    return Apod::pagina((int) $r->query('pagina', 1), 25, $d, $h);
                })(),
                'buscar' => Apod::pagina((int) $r->query('pagina', 1), 25, null, null, (string) $r->query('q', '')),
                default => Apod::hoy(),
            };
        });
    }

    public function apiAsteroides(Request $r, string $que)
    {
        return $this->responder(fn () => match ($que) {
            'semana' => Asteroides::semana($this->fecha($r->query('inicio'), now()->startOfDay(), Carbon::parse('1900-01-01'))),
            'detalle' => Asteroides::detalle((string) $r->query('id')),
            'cercanos' => Asteroides::cercanos((int) $r->query('dias', 60), (float) min(50, max(1, (float) $r->query('ld', 10)))),
            'bolidos' => Asteroides::bolidos((int) $r->query('limite', 200)),
            'riesgo' => Asteroides::riesgo(),
            default => throw new RuntimeException('Consulta no válida.'),
        });
    }

    public function apiTierra(Request $r, string $que)
    {
        return $this->responder(fn () => match ($que) {
            'epic' => Tierra::epic((string) $r->query('tipo', 'natural'), $r->query('fecha') ? $this->fecha($r->query('fecha')) : null),
            'epic-fechas' => ['fechas' => Tierra::epicFechas((string) $r->query('tipo', 'natural'))],
            'eventos' => Tierra::eventos((string) $r->query('estado', 'open'), (int) $r->query('dias', 30), (string) $r->query('categoria', '')),
            default => throw new RuntimeException('Consulta no válida.'),
        });
    }

    public function apiClima(Request $r, string $que)
    {
        return $this->responder(function () use ($r, $que) {
            if ($que === 'resumen') {
                return ClimaEspacial::resumen(max(7, min(90, (int) $r->query('dias', 30))));
            }
            $hasta = $this->fecha($r->query('hasta'));
            $desde = $this->fecha($r->query('desde'), $hasta->copy()->subDays(30));
            if ($desde->gt($hasta) || $desde->diffInDays($hasta) > 366) {
                throw new RuntimeException('Elija un periodo de hasta un año.');
            }

            return ClimaEspacial::eventos($que, $desde, $hasta);
        });
    }

    public function apiBiblioteca(Request $r, string $que)
    {
        return $this->responder(fn () => match ($que) {
            'buscar' => Biblioteca::buscar((string) $r->query('q', ''), (string) $r->query('tipo', ''), $r->integer('desde') ?: null, $r->integer('hasta') ?: null, (int) $r->query('pagina', 1)),
            'archivos' => Biblioteca::archivos((string) $r->query('id', '')),
            default => throw new RuntimeException('Consulta no válida.'),
        });
    }

    public function apiExoplanetas(Request $r, string $que)
    {
        return $this->responder(fn () => match ($que) {
            'buscar' => Exoplanetas::buscar((string) $r->query('q', ''), (string) $r->query('metodo', ''), (string) $r->query('orden', 'reciente'), $r->boolean('habitables'), (int) $r->query('pagina', 1)),
            'resumen' => Exoplanetas::resumen(),
            default => throw new RuntimeException('Consulta no válida.'),
        });
    }

    /** Datos breves para el tablero de inicio: cada tarjeta se carga por separado y falla sola. */
    public function apiInicio(string $que)
    {
        return $this->responder(fn () => match ($que) {
            'apod' => Apod::hoy(),
            'asteroides' => (function () {
                $s = Asteroides::semana(now()->startOfDay());
                $hoy = now()->format('Y-m-d');

                return ['hoy' => collect($s['por_dia'])->firstWhere('fecha', $hoy), 'resumen' => $s['resumen']];
            })(),
            'eventos' => (function () {
                $e = Tierra::eventos('open', 30);

                return ['total' => count($e['eventos']), 'por_categoria' => array_slice($e['por_categoria'], 0, 4)];
            })(),
            'clima' => (function () {
                $c = ClimaEspacial::resumen(7);

                return collect($c)->only(['llamaradas', 'llamaradas_x', 'llamaradas_m', 'mas_fuerte', 'kp_max', 'escala_max', 'eyecciones'])->all();
            })(),
            'exoplanetas' => collect(Exoplanetas::resumen())->only(['total', 'este_anio', 'habitables', 'mas_cercano'])->all(),
            default => throw new RuntimeException('Consulta no válida.'),
        });
    }

    // ───────── Favoritos

    public function favorito(Request $r)
    {
        // Un enlace o imagen fuera de la NASA no bloquea el favorito: simplemente no se guarda.
        foreach (['imagen', 'enlace'] as $campo) {
            $v = $r->input($campo);
            if (is_string($v) && !preg_match('~^(https://[\w.-]*(nasa\.gov|caltech\.edu)/|/nasa)~i', $v)) {
                $r->merge([$campo => null]);
            }
        }
        $d = $r->validate([
            'tipo' => 'required|in:apod,imagen,asteroide,epic,evento,exoplaneta',
            'ref' => 'required|string|max:120',
            'titulo' => 'required|string|max:250',
            'imagen' => ['nullable', 'string', 'max:600', 'regex:~^https://[\w.-]*(nasa\.gov|caltech\.edu)/~i'],
            'enlace' => ['nullable', 'string', 'max:600', 'regex:~^(https://[\w.-]*(nasa\.gov|caltech\.edu)/|/nasa)~i'],
            'datos' => 'nullable|array|max:30',
        ]);
        $u = $r->user();
        $f = NasaFavorito::where('user_id', $u->id)->where('tipo', $d['tipo'])->where('ref', $d['ref'])->first();
        if ($f) {
            $f->delete();

            return response()->json(['ok' => true, 'favorito' => false]);
        }
        abort_if(NasaFavorito::where('user_id', $u->id)->count() >= 500, 422, 'Llegó al máximo de 500 favoritos. Quite algunos.');
        NasaFavorito::create($d + ['user_id' => $u->id]);

        return response()->json(['ok' => true, 'favorito' => true]);
    }

    public function misFavoritos(Request $r)
    {
        return response()->json(NasaFavorito::where('user_id', $r->user()->id)->get(['tipo', 'ref'])->map(fn ($f) => $f->tipo.':'.$f->ref));
    }

    // ───────── Configuración (solo admin)

    public function configuracion()
    {
        $conf = Configuracion::actual();

        return $this->vista('configuracion', [
            'conf' => $conf,
            'tieneLlave' => filled($conf->nasa_api_key),
            'llaveEnv' => filled(config('services.nasa.key')),
            'uso' => Cliente::uso(7),
            'estado' => Cliente::estado(),
            'servicios' => Cliente::SERVICIOS,
        ]);
    }

    public function guardarConfiguracion(Request $r)
    {
        $d = $r->validate([
            'nasa_api_key' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9]{20,80}$/'],
            'quitar_llave' => 'nullable|boolean',
        ], ['nasa_api_key.regex' => 'La llave de api.nasa.gov tiene solo letras y números (unos 40 caracteres).']);
        $conf = Configuracion::actual();
        $cambios = ['nasa_negocios' => $r->boolean('nasa_negocios'), 'nasa_clientes' => $r->boolean('nasa_clientes')];
        if ($r->boolean('quitar_llave')) {
            $cambios['nasa_api_key'] = null;
        } elseif (filled($d['nasa_api_key'] ?? null)) {
            $cambios['nasa_api_key'] = $d['nasa_api_key'];
        }
        $conf->update($cambios);
        Cliente::vaciar();
        Actividad::registrar('nasa.configuracion', 'Negocios: '.($conf->nasa_negocios ? 'sí' : 'no').' · clientes: '.($conf->nasa_clientes ? 'sí' : 'no').' · llave: '.($conf->nasa_api_key ? 'propia' : 'DEMO_KEY'));

        return back()->with('mensaje', 'Configuración del módulo NASA guardada.');
    }

    /** Prueba la llave con una consulta mínima y muestra el límite que informa la NASA. */
    public function probar()
    {
        try {
            $r = Http::timeout(12)->acceptJson()->get('https://api.nasa.gov/neo/rest/v1/stats', ['api_key' => Cliente::llave()]);
        } catch (\Throwable) {
            return back()->withErrors(['general' => 'No se pudo conectar con api.nasa.gov desde el servidor.']);
        }
        $lim = $r->header('X-RateLimit-Limit');
        if ($lim !== null && $lim !== '') {
            \Illuminate\Support\Facades\Cache::forever('nasa:limite', ['limite' => (int) $lim, 'quedan' => (int) $r->header('X-RateLimit-Remaining'), 'demo' => Cliente::usaDemo(), 'cuando' => now()->toIso8601String()]);
        }
        if ($r->status() === 403 || $r->status() === 401) {
            return back()->withErrors(['general' => 'La NASA rechazó la llave. Revise que esté bien copiada.']);
        }
        if ($r->status() === 429) {
            return back()->withErrors(['general' => 'La llave funciona, pero se agotó su límite por esta hora.']);
        }

        return back()->with('mensaje', $r->successful()
            ? 'La llave funciona. Límite: '.($lim ?: '?').' consultas por hora; quedan '.($r->header('X-RateLimit-Remaining') ?: '?').'.'
            : 'La NASA respondió con error '.$r->status().'.');
    }

    public function vaciar()
    {
        Cliente::vaciar();

        return back()->with('mensaje', 'Listo: las próximas consultas traerán datos nuevos de la NASA.');
    }
}
