<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Services\WhatsApp\Acceso;
use App\Services\WhatsApp\Mensajeria;
use App\Support\AntiBot;
use Illuminate\Http\Request;
use RuntimeException;

/** Iniciar sesión con un código que llega por WhatsApp (sin contraseña). */
class WhatsAppLoginController extends Controller
{
    public const PAISES = ['+506' => '🇨🇷 +506', '+505' => '🇳🇮 +505', '+504' => '🇭🇳 +504', '+503' => '🇸🇻 +503', '+502' => '🇬🇹 +502', '+507' => '🇵🇦 +507', '+1' => '🇺🇸 +1', '+34' => '🇪🇸 +34', '+52' => '🇲🇽 +52'];

    public function mostrar()
    {
        abort_unless(Acceso::disponible(), 404);

        return view('auth.whatsapp', ['paises' => self::PAISES]);
    }

    public function enviar(Request $r, Acceso $acceso)
    {
        abort_unless(Acceso::disponible(), 404);
        $d = $r->validate(['codigo_pais' => 'required|string|max:5', 'numero' => 'required|string|max:25'], [], ['numero' => 'número de WhatsApp']);
        if (AntiBot::esRobot($r)) {
            Actividad::registrar('robot_bloqueado', 'login whatsapp · '.$r->ip());

            return back()->withInput()->withErrors(['numero' => 'No pudimos procesar el formulario. Espere unos segundos e intente de nuevo.']);
        }
        $wa = Mensajeria::waId(str_starts_with(trim($d['numero']), '+') ? '' : $d['codigo_pais'], $d['numero']);
        if (!$wa) {
            return back()->withInput()->withErrors(['numero' => 'Escriba un número válido.']);
        }
        $u = Acceso::usuarioPorNumero($wa);
        if ($u) {
            try {
                $acceso->enviarCodigo($u, $wa, 'wa_login');
                Actividad::registrar('login_whatsapp_codigo', Acceso::bonito($wa));
            } catch (RuntimeException $e) {
                // Con espera pendiente se sigue igual (el código anterior sigue sirviendo); otro error sí se muestra.
                if (!str_starts_with($e->getMessage(), 'Espere')) {
                    report($e);

                    return back()->withInput()->withErrors(['numero' => 'No se pudo enviar el código por WhatsApp en este momento. Entre con su contraseña o intente más tarde.']);
                }
            }
        }
        $r->session()->put('wa_login', ['wa' => $wa, 'en' => now()->timestamp]);

        // Mismo mensaje exista o no el número.
        return redirect()->route('login.whatsapp.codigo')->with('mensaje', 'Si ese número está verificado en una cuenta, le llegó un código por WhatsApp.');
    }

    public function codigo(Request $r)
    {
        $s = $r->session()->get('wa_login');
        if (!$s) {
            return redirect()->route('login.whatsapp');
        }

        return view('auth.whatsapp-codigo', ['numero' => Acceso::bonito($s['wa']), 'minutos' => Acceso::MINUTOS]);
    }

    public function entrar(Request $r)
    {
        $d = $r->validate(['codigo' => 'required|string|max:10']);
        $s = $r->session()->get('wa_login');
        if (!$s || now()->timestamp - $s['en'] > Acceso::MINUTOS * 60) {
            $r->session()->forget('wa_login');

            return redirect()->route('login.whatsapp')->withErrors(['numero' => 'El código venció. Pida uno nuevo.']);
        }
        $u = Acceso::usuarioPorNumero($s['wa']);
        $error = $u ? Acceso::comprobar($u, $d['codigo'], 'wa_login') : 'El código no es válido.';
        if ($error) {
            Actividad::registrar('login_fallido', 'whatsapp '.Acceso::bonito($s['wa']));

            return back()->withErrors(['codigo' => $error]);
        }
        $r->session()->forget('wa_login');

        return LoginController::abrirSesion($r, $u, $r->boolean('recordar'), 'login_whatsapp');
    }
}
