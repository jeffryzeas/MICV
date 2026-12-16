<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Mensaje;
use App\Services\WhatsApp\Conexion;
use App\Services\WhatsApp\Mensajeria;
use Illuminate\Http\Request;
use RuntimeException;

/** Vincular el WhatsApp del negocio con la API oficial de Meta. */
class ConexionController extends Controller
{
    public function index()
    {
        $c = Cuenta::actual();
        $hoy = Mensaje::where('direccion', 'out')->where('enviado_en', '>=', today());

        return view('whatsapp.conexion', [
            'cuenta' => $c,
            'webhook' => Conexion::urlWebhook(),
            'publico' => str_starts_with(Conexion::urlWebhook(), 'https://'),
            'dominio' => parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost(),
            'stats' => [
                'hoy' => (clone $hoy)->count(),
                'plantillas_hoy' => (clone $hoy)->where('tipo', 'template')->count(),
                'recibidos_hoy' => Mensaje::where('direccion', 'in')->where('created_at', '>=', today())->count(),
                'fallidos_7' => Mensaje::where('estado', 'fallido')->where('updated_at', '>=', now()->subDays(7))->count(),
            ],
        ]);
    }

    public function guardarApp(Request $r)
    {
        $d = $r->validate([
            'app_id' => 'required|regex:/^\d{5,25}$/',
            'app_secret' => 'nullable|regex:/^[a-f0-9]{32}$/i',
            'config_id' => 'nullable|regex:/^\d{5,25}$/',
            'version' => 'required|regex:/^v\d{2}\.0$/',
        ], [
            'app_id.regex' => 'El ID de la app son solo números.',
            'app_secret.regex' => 'La clave secreta de la app tiene 32 letras y números (Configuración de la app → Básica).',
            'config_id.regex' => 'El ID de configuración son solo números.',
            'version.regex' => 'Versión con el formato v26.0.',
        ]);
        $c = Cuenta::actual();
        $c->fill(['app_id' => $d['app_id'], 'config_id' => $d['config_id'] ?? null, 'version' => $d['version']]);
        if (!empty($d['app_secret'])) {
            $c->app_secret = $d['app_secret'];
        }
        $c->save();
        Actividad::registrar('whatsapp_app', $c->app_id);

        return back()->with('mensaje', 'Datos de la app de Meta guardados.');
    }

    /** Lo llama la ventana de Meta al terminar «Vincular con Meta». */
    public function completar(Request $r, Conexion $x)
    {
        $d = $r->validate([
            'code' => 'required|string|max:1000', 'waba_id' => 'nullable|regex:/^\d{5,25}$/', 'business_id' => 'nullable|regex:/^\d{5,25}$/',
            'coexistencia' => 'boolean', 'phone_number_id' => 'nullable|regex:/^\d{5,25}$/',
        ]);
        try {
            $x->completarRegistro($d['code'], $d['waba_id'] ?? null, $d['phone_number_id'] ?? null, $d['business_id'] ?? null, $r->boolean('coexistencia'));
        } catch (RuntimeException $e) {
            Cuenta::actual()->update(['ultimo_error' => $e->getMessage()]);

            return response()->json(['message' => $e->getMessage()], 422);
        }
        $c = Cuenta::actual();

        return response()->json(['ok' => true, 'numero' => $c->numero, 'nombre' => $c->nombre_verificado]);
    }

    public function manual(Request $r, Conexion $x)
    {
        $d = $r->validate([
            'phone_number_id' => 'required|regex:/^\d{5,25}$/',
            'waba_id' => 'required|regex:/^\d{5,25}$/',
            'token' => 'required|string|min:50|max:1000|regex:/^[A-Za-z0-9]+$/',
        ], ['token.regex' => 'La llave de acceso son solo letras y números (sin espacios).', 'token.min' => 'Esa llave de acceso parece incompleta.']);
        try {
            $x->conectarManual($d['phone_number_id'], $d['waba_id'], $d['token']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['token' => $e->getMessage()])->withInput($r->except('token'));
        }

        return back()->with('mensaje', 'WhatsApp vinculado: '.Cuenta::actual()->numero);
    }

    public function refrescar(Conexion $x)
    {
        return $this->intentar(fn () => $x->refrescar(), 'Datos actualizados desde Meta.');
    }

    public function sincronizar(Conexion $x)
    {
        $c = Cuenta::actual();
        if (!$c->puedeSincronizar()) {
            return back()->with('error', 'Meta solo permite traer los contactos y el historial una vez, en las 24 horas siguientes a vincular.');
        }
        $hecho = $x->sincronizarCelular();

        return back()->with($hecho ? 'mensaje' : 'error', $hecho ? 'Pedido enviado: los contactos y chats del celular van llegando en unos minutos.' : (Cuenta::actual()->ultimo_error ?: 'No se pudo pedir la sincronización.'));
    }

    /** Activa o apaga «Entrar con un código por WhatsApp» para todos los usuarios. */
    public function acceso(Request $r)
    {
        Cuenta::actual()->update(['login_whatsapp' => $r->boolean('activo')]);

        return back()->with('mensaje', $r->boolean('activo') ? 'Los usuarios con número verificado pueden entrar con un código por WhatsApp.' : 'Se apagó la entrada con código por WhatsApp.');
    }

    public function webhook(Conexion $x)
    {
        return $this->intentar(fn () => $x->configurarWebhook(), 'Meta ya envía los mensajes de los clientes a este sistema.');
    }

    public function probar(Request $r, Conexion $x)
    {
        $d = $r->validate(['numero' => 'required|string|max:25', 'codigo' => 'nullable|string|max:5']);
        $wa = Mensajeria::waId(str_starts_with(trim($d['numero']), '+') ? '' : ($d['codigo'] ?? '+505'), $d['numero']);
        if (!$wa) {
            return back()->withErrors(['numero' => 'Número no válido.']);
        }

        return $this->intentar(fn () => $x->probar($wa), fn () => 'Mensaje de prueba enviado a +'.$wa.' (plantilla «'.$x->ultimaPrueba.'»).');
    }

    public function limite(Request $r)
    {
        $d = $r->validate(['limite_diario' => 'required|integer|min:1|max:100000']);
        Cuenta::actual()->update($d);

        return back()->with('mensaje', 'Tope diario actualizado.');
    }

    public function desconectar(Conexion $x)
    {
        $x->desconectar();

        return back()->with('mensaje', 'WhatsApp desvinculado de este sistema. Las conversaciones guardadas se conservan.');
    }

    private function intentar(\Closure $f, string|\Closure $ok)
    {
        try {
            $f();
            Cuenta::actual()->update(['ultimo_error' => null]);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('mensaje', $ok instanceof \Closure ? $ok() : $ok);
    }
}
