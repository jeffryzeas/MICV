<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\CodigoVerificacion;
use App\Models\User;
use App\Services\Verificacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cuenta propia de un cliente que se registró (o a quien se le creó acceso):
 * activar/desactivar, verificar correo, enviar código para cambiar contraseña y cerrar sus sesiones.
 */
class ClienteCuentaController extends Controller
{
    private function cuenta(Request $r, Cliente $cliente, bool $soloAdmin = false): User
    {
        $u = $r->user();
        abort_unless($cliente->esVisiblePara($u), 403);
        abort_unless($u->esAdmin() || (!$soloAdmin && $u->esEncargado() && $u->tienePermiso('clientes.acceso')), 403, 'No tiene permiso para administrar cuentas de clientes.');
        $cuenta = $cliente->user_id ? User::find($cliente->user_id) : null;
        abort_unless($cuenta && $cuenta->esCliente(), 404, 'Esta persona no tiene cuenta propia.');

        return $cuenta;
    }

    /** Sesiones abiertas (base de datos de sesiones) y la última actividad. */
    public static function sesiones(User $cuenta): array
    {
        if (config('session.driver') !== 'database') {
            return ['abiertas' => null, 'ultima' => null];
        }
        $limite = now()->subMinutes((int) config('session.lifetime', 120))->timestamp;
        $q = DB::table(config('session.table', 'sessions'))->where('user_id', $cuenta->id);
        $ultima = (clone $q)->max('last_activity');

        return [
            'abiertas' => (clone $q)->where('last_activity', '>=', $limite)->count(),
            'ultima' => $ultima ? \Illuminate\Support\Carbon::createFromTimestamp($ultima) : null,
        ];
    }

    private static function cerrarSesiones(User $cuenta): int
    {
        $n = config('session.driver') === 'database'
            ? DB::table(config('session.table', 'sessions'))->where('user_id', $cuenta->id)->delete()
            : 0;
        // «Recordarme» deja de servir en todos los equipos.
        $cuenta->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        return $n;
    }

    public function estado(Request $r, Cliente $cliente)
    {
        abort_if($cliente->esEmpresa(), 404, 'Las empresas son clientes de facturación de su negocio; no tienen CV en MiCV.');
        $cuenta = $this->cuenta($r, $cliente);
        $d = $r->validate(['activo' => 'required|boolean']);
        $activo = (bool) $d['activo'];
        $cuenta->forceFill(['activo' => $activo])->save();
        if (!$activo) {
            self::cerrarSesiones($cuenta);
        }
        Actividad::registrar('cliente_cuenta_'.($activo ? 'activar' : 'desactivar'), '#'.$cliente->id.' '.$cuenta->usuario);

        return back()->with('mensaje', $activo ? 'La cuenta quedó activa: ya puede ingresar.' : 'La cuenta quedó desactivada y se cerraron sus sesiones.');
    }

    public function verificar(Request $r, Cliente $cliente)
    {
        abort_if($cliente->esEmpresa(), 404, 'Las empresas son clientes de facturación de su negocio; no tienen CV en MiCV.');
        $cuenta = $this->cuenta($r, $cliente, soloAdmin: true);
        if ($cuenta->email_verified_at) {
            return back()->with('mensaje', 'El correo ya estaba verificado.');
        }
        $cuenta->forceFill(['email_verified_at' => now()])->save();
        CodigoVerificacion::where('user_id', $cuenta->id)->where('tipo', 'verificacion')->whereNull('usado_en')->delete();
        Actividad::registrar('usuario_verificar_manual', '#'.$cliente->id.' '.$cuenta->email);

        return back()->with('mensaje', 'Correo marcado como verificado.');
    }

    public function recuperar(Request $r, Cliente $cliente)
    {
        abort_if($cliente->esEmpresa(), 404, 'Las empresas son clientes de facturación de su negocio; no tienen CV en MiCV.');
        $cuenta = $this->cuenta($r, $cliente);
        abort_unless($cuenta->activo, 422, 'Primero active la cuenta.');
        abort_unless(filled($cuenta->email), 422, 'La cuenta no tiene correo.');
        if ($espera = Verificacion::puedeReenviar($cuenta, 'recuperar')) {
            return back()->withErrors(['general' => "Ya se envió un código hace poco. Espere $espera segundos para enviar otro."]);
        }
        $res = Verificacion::enviar($cuenta, 'recuperar');
        Actividad::registrar('cliente_cuenta_recuperar', '#'.$cliente->id.' '.$cuenta->email);
        if (!$res['enviado']) {
            return back()->withErrors(['general' => 'No se pudo enviar el correo en este momento.'.($res['codigo_debug'] ? ' Código (solo local): '.$res['codigo_debug'] : '')]);
        }

        return back()->with('mensaje', 'Se envió a '.$cuenta->email.' un código para que cambie su contraseña en «¿Olvidó su contraseña?».');
    }

    public function cerrar(Request $r, Cliente $cliente)
    {
        abort_if($cliente->esEmpresa(), 404, 'Las empresas son clientes de facturación de su negocio; no tienen CV en MiCV.');
        $cuenta = $this->cuenta($r, $cliente);
        $n = self::cerrarSesiones($cuenta);
        Actividad::registrar('cliente_cuenta_sesiones', '#'.$cliente->id.' '.$cuenta->usuario.' ('.$n.')');

        return back()->with('mensaje', $n ? "Se cerraron $n sesiones. Deberá ingresar de nuevo." : 'No tenía sesiones abiertas. También se desactivó «Recordarme».');
    }
}
