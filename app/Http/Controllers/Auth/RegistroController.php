<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\RegistroPendiente;
use App\Models\User;
use App\Services\Correo;
use App\Services\Recaptcha;
use App\Services\RegistroTelegram;
use App\Services\WhatsApp\Acceso;
use App\Services\Verificacion;
use App\Support\AntiBot;
use App\Support\Navegacion;
use App\Support\Pais;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Registro abierto: cualquier persona crea su cuenta para hacer su propio CV. */
class RegistroController extends Controller
{
    public function mostrar()
    {
        abort_unless(Configuracion::actual()->registro_abierto, 404);

        return response()->view('auth.registro', ['telegramDisponible' => RegistroTelegram::disponible(), 'whatsappDisponible' => Acceso::puedeEnviarCodigos()])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function guardar(Request $request)
    {
        abort_unless(Configuracion::actual()->registro_abierto, 404);

        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        // Número elegido con su código de país (select) + el número: se arma en formato +50688887777.
        $canalPedido = (string) $request->input('canal', 'correo');
        if (in_array($canalPedido, ['telegram', 'whatsapp'], true) && $request->filled('telefono_numero')) {
            $request->merge(['telefono_'.$canalPedido => self::armarTelefono((string) $request->input('telefono_codigo'), (string) $request->input('telefono_numero'))]);
        }
        $d = $request->validate([
            'canal' => ['nullable', 'in:correo,telegram,whatsapp'],
            'telefono_telegram' => ['nullable', 'required_if:canal,telegram', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/D'],
            'telefono_whatsapp' => ['nullable', 'required_if:canal,whatsapp', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/D'],
            'pais' => ['required', Rule::in(Pais::codigos())],
            'primer_nombre' => ['required', 'string', 'max:60'],
            'primer_apellido' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::min(8)],
            'acepto' => ['accepted'],
        ], [
            'telefono_telegram.regex' => 'Elija el código de país y escriba su número completo.',
            'telefono_whatsapp.regex' => 'Elija el código de país y escriba su número completo.',
            'telefono_whatsapp.required_if' => 'Escriba su número de WhatsApp.',
            'telefono_telegram.required_if' => 'Escriba su número de Telegram.',
            'email.unique' => 'Ya existe una cuenta con ese correo. Inicie sesión.',
            'acepto.accepted' => 'Debe aceptar los Términos y condiciones y la Política de privacidad.',
        ], ['pais' => 'país del documento', 'primer_nombre' => 'nombre', 'primer_apellido' => 'apellido', 'email' => 'correo', 'password' => 'contraseña']);

        if (AntiBot::esRobot($request)) {
            Actividad::registrar('robot_bloqueado', 'registro · '.$request->ip());

            return redirect()->to(Navegacion::formulario($request))->withInput($request->except('password', 'password_confirmation'))->withErrors(['general' => 'No pudimos procesar el formulario. Espere unos segundos e intente de nuevo.']);
        }
        if ($error = Recaptcha::verificar($request->input('recaptcha_token'), 'registro', in_array($d['canal'] ?? 'correo', ['telegram', 'whatsapp'], true))) {
            return redirect()->to(Navegacion::formulario($request))->withInput($request->except('password', 'password_confirmation'))->withErrors(['general' => $error]);
        }

        $canal = $d['canal'] ?? 'correo';
        if ($canal === 'telegram') {
            if (! RegistroTelegram::disponible()) {
                return redirect()->to(Navegacion::formulario($request))->withInput($request->except(['password', 'password_confirmation']))->withErrors(['canal' => 'Telegram del sistema no está disponible para verificar registros. Elija correo electrónico.']);
            }
            if (User::where('telegram_telefono_hash', RegistroTelegram::huella($d['telefono_telegram']))->exists()) {
                return redirect()->to(Navegacion::formulario($request))->withErrors(['telefono_telegram' => 'Ese número ya tiene una cuenta. Inicie sesión.']);
            }
        }
        if ($canal === 'whatsapp') {
            if (! Acceso::puedeEnviarCodigos()) {
                return redirect()->to(Navegacion::formulario($request))->withInput($request->except(['password', 'password_confirmation']))->withErrors(['canal' => 'WhatsApp del sistema no está disponible para verificar registros. Elija otro medio.']);
            }
            if (User::where('whatsapp_hash', Acceso::huella(ltrim($d['telefono_whatsapp'], '+')))->exists()) {
                return redirect()->to(Navegacion::formulario($request))->withInput($request->except(['password', 'password_confirmation']))->withErrors(['telefono_whatsapp' => 'Ese número de WhatsApp ya tiene una cuenta. Inicie sesión.']);
            }
        }

        // La cuenta NO se crea todavía: queda en espera hasta que la persona
        // confirme su correo con el código.
        RegistroPendiente::limpiarViejos();
        $this->pendiente($request)?->delete();
        $codigo = (string) random_int(100000, 999999);
        $pendiente = RegistroPendiente::create([
            'token' => Str::random(48),
            'canal' => $canal, 'entrega_revision' => (string) Str::uuid(),
            'email' => $d['email'],
            'datos' => [
                'telefono_telegram' => $canal === 'telegram' ? $d['telefono_telegram'] : null,
                'telefono_whatsapp' => $canal === 'whatsapp' ? $d['telefono_whatsapp'] : null,
                'pais' => $d['pais'],
                'primer_nombre' => trim($d['primer_nombre']),
                'primer_apellido' => trim($d['primer_apellido']),
                'password' => Hash::make($d['password']),
                'terminos' => Configuracion::actual()->legal_version ?: '1.0',
            ],
            'codigo' => Hash::make($codigo),
            'expira_en' => now()->addMinutes(Verificacion::MINUTOS),
            'enviado_en' => now(),
            'ip' => $request->ip(),
        ]);
        $request->session()->put('registro_token', $pendiente->token);
        Actividad::registrar('registro_iniciado', $d['email']);

        return redirect()->route('registro.codigo')->with($this->enviarCodigo($pendiente, $codigo));
    }

    /** Pantalla para escribir el código (todavía sin cuenta). */
    public function codigoMostrar(Request $request)
    {
        $p = $this->pendiente($request);
        if (! $p) {
            return redirect()->route('registro.mostrar')->withErrors(['general' => 'Su registro venció o no se encontró. Llénelo otra vez, por favor.']);
        }
        $espera = max(0, (int) ceil(Verificacion::ESPERA_REENVIO - $p->enviado_en->diffInSeconds(now())));

        return view('auth.registro-codigo', ['p' => $p, 'espera' => $espera]);
    }

    public function codigoGuardar(Request $request)
    {
        $request->validate(['codigo' => ['required', 'string', 'regex:/^[0-9]{6}$/D']]);
        $pendiente = $this->pendiente($request);
        if (! $pendiente) {
            return redirect()->route('registro.mostrar')->withErrors(['general' => 'Su registro venció. Llénelo otra vez, por favor.']);
        }
        try {
            $resultado = DB::transaction(function () use ($pendiente, $request) {
                $p = RegistroPendiente::whereKey($pendiente->id)->lockForUpdate()->first();
                if (! $p) {
                    return ['error' => 'Este registro ya fue atendido. Inicie sesión.'];
                }
                if ($p->expira_en->isPast()) {
                    return ['error' => 'El código venció. Pida uno nuevo.'];
                }
                if ($p->intentos >= Verificacion::INTENTOS) {
                    return ['error' => 'Demasiados intentos con este código. Pida uno nuevo.'];
                }
                if (! Hash::check($request->input('codigo'), $p->codigo)) {
                    $p->increment('intentos');

                    return ['error' => 'Código incorrecto. Le quedan '.(Verificacion::INTENTOS - $p->intentos).' intento(s).'];
                }
                if (User::where('email', $p->email)->exists()) {
                    return ['error' => 'Ya existe una cuenta con ese correo. Inicie sesión.'];
                }
                $d = $p->datos;
                $pais = Pais::de($d['pais']);
                if ($p->canal === 'telegram') {
                    if (empty($d['telegram_id'])) {
                        return ['error' => 'El código aún se está enviando. Espere un momento.'];
                    }
                    if (User::where('telegram_telefono_hash', RegistroTelegram::huella($d['telefono_telegram']))->orWhere('telegram_verificado_id', $d['telegram_id'])->exists()) {
                        return ['error' => 'Ese número de Telegram ya tiene una cuenta. Inicie sesión.'];
                    }
                }
                if ($p->canal === 'whatsapp' && User::where('whatsapp_hash', Acceso::huella(ltrim($d['telefono_whatsapp'], '+')))->exists()) {
                    return ['error' => 'Ese número de WhatsApp ya tiene una cuenta. Inicie sesión.'];
                }
                $user = User::create([
                    'usuario' => $this->usuarioLibre($p->email),
                    'name' => trim($d['primer_nombre'].' '.$d['primer_apellido']),
                    'email' => $p->email,
                    'password' => $d['password'], // ya viene con hash
                    'rol' => 'cliente',
                    'activo' => true,
                    'terminos_version' => $d['terminos'],
                    'terminos_aceptados_en' => $p->created_at,
                ]);
                if ($p->canal === 'telegram') {
                    abort_unless(! empty($d['telegram_id']), 409, 'El envío del código aún no se ha iniciado. Espere un momento.');
                    $user->forceFill(['telegram_telefono' => $d['telefono_telegram'], 'telegram_telefono_hash' => RegistroTelegram::huella($d['telefono_telegram']), 'telegram_verificado_id' => $d['telegram_id'], 'telegram_verificado_en' => now()])->save();
                } elseif ($p->canal === 'whatsapp') {
                    $wa = ltrim($d['telefono_whatsapp'], '+');
                    $user->forceFill(['whatsapp_telefono' => $wa, 'whatsapp_hash' => Acceso::huella($wa), 'whatsapp_verificado_en' => now()])->save();
                } else {
                    $user->forceFill(['email_verified_at' => now()])->save();
                }
                [$prefijo,$numero] = match ($p->canal) {
                    'telegram' => RegistroTelegram::dividirTelefono($d['telefono_telegram']),
                    'whatsapp' => RegistroTelegram::dividirTelefono($d['telefono_whatsapp']),
                    default => [$pais['telefono'] ?: null, null],
                };
                Cliente::create([
                    'user_id' => $user->id,
                    'pais' => $d['pais'],
                    'tipo_documento' => array_key_first($pais['documentos']),
                    'numero_documento' => null,
                    'primer_nombre' => $d['primer_nombre'],
                    'primer_apellido' => $d['primer_apellido'],
                    'nacionalidad' => null,
                    'telefono_codigo_pais' => $prefijo,
                    'telefono' => $numero,
                    'correo' => $p->email,
                    'activo' => true,
                    'creado_por' => $user->id,
                ]);
                $p->delete();

                return ['user' => $user, 'datos' => $d];
            });
        } catch (QueryException $e) {
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                return redirect()->to(Navegacion::formulario($request))->withErrors(['codigo' => 'La cuenta ya fue registrada. Inicie sesión.']);
            }
            throw $e;
        }
        if (isset($resultado['error'])) {
            return redirect()->to(Navegacion::formulario($request))->withErrors(['codigo' => $resultado['error']]);
        }
        $user = $resultado['user'];
        $d = $resultado['datos'];
        Auth::login($user);
        $request->session()->forget('registro_token');
        $request->session()->regenerate();
        Actividad::registrar('registro_publico', 'Usuario #'.$user->id);
        if ($user->email_verified_at) {
            try {
                Correo::enviar($user->email, 'Bienvenido(a) a '.Configuracion::actual()->nombre_negocio, 'correos.bienvenida', ['nombre' => $d['primer_nombre']]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return redirect()->route('mi-cv.panel')->with('mensaje', 'Cuenta creada y verificada. Su usuario es '.$user->usuario.'. Ya puede llenar sus datos y descargar su CV.');
    }

    public function codigoEstado(Request $r)
    {
        $p = $this->pendiente($r);
        abort_unless($p, 404);

        return response()->json(['estado' => $p->entrega_estado, 'detalle' => $p->entrega_error, 'vencido' => $p->expira_en->isPast()])->header('Cache-Control', 'private, no-store');
    }

    public function codigoReenviar(Request $request)
    {
        $p = $this->pendiente($request);
        if (! $p) {
            return redirect()->route('registro.mostrar');
        }
        $espera = (int) ceil(Verificacion::ESPERA_REENVIO - $p->enviado_en->diffInSeconds(now()));
        if ($espera > 0) {
            return redirect()->to(Navegacion::formulario($request))->withErrors(['codigo' => "Espere $espera segundos para pedir otro código."]);
        }
        $codigo = (string) random_int(100000, 999999);
        $p->update(['entrega_revision' => (string) Str::uuid(), 'entrega_estado' => null, 'entrega_error' => null, 'codigo' => Hash::make($codigo), 'expira_en' => now()->addMinutes(Verificacion::MINUTOS), 'intentos' => 0, 'enviado_en' => now()]);

        return redirect()->to(Navegacion::formulario($request))->with($this->enviarCodigo($p, $codigo));
    }

    /** "Me equivoqué de correo": borra el registro en espera y vuelve al formulario. */
    public function codigoCancelar(Request $request)
    {
        $this->pendiente($request)?->delete();
        $request->session()->forget('registro_token');

        return redirect()->route('registro.mostrar');
    }

    protected function pendiente(Request $request): ?RegistroPendiente
    {
        $token = (string) $request->session()->get('registro_token', '');
        if ($token === '') {
            return null;
        }
        $p = RegistroPendiente::where('token', $token)->first();
        if ($p && $p->created_at->lt(now()->subHours(RegistroPendiente::HORAS_VIGENCIA))) {
            $p->delete();

            return null;
        }

        return $p;
    }

    protected function enviarCodigo(RegistroPendiente $p, string $codigo): array
    {
        if ($p->canal === 'telegram') {
            return app(RegistroTelegram::class)->enviar($p, $codigo);
        }
        if ($p->canal === 'whatsapp') {
            try {
                app(Acceso::class)->mandar(ltrim((string) $p->datos['telefono_whatsapp'], '+'), $codigo);
                $p->update(['entrega_estado' => 'enviado', 'entrega_error' => null]);

                return ['mensaje' => 'Le enviamos un código de 6 dígitos por WhatsApp. En el mensaje puede tocar «Copiar código».'];
            } catch (\Throwable $e) {
                report($e);

                return ['aviso_correo' => 'WhatsApp no aceptó el envío: '.$e->getMessage(), 'codigo_debug' => (config('app.debug') && app()->environment('local')) ? $codigo : null];
            }
        }
        try {
            Correo::enviar($p->email, "Su código de verificación: $codigo", 'correos.codigo', [
                'nombre' => $p->nombre(), 'codigo' => $codigo, 'minutos' => Verificacion::MINUTOS, 'tipo' => 'verificacion',
            ]);

            return ['mensaje' => 'Le enviamos un código de 6 dígitos a su correo. Revise también la carpeta de spam.'];
        } catch (\Throwable $e) {
            return ['aviso_correo' => $e->getMessage(), 'codigo_debug' => (config('app.debug') && app()->environment('local')) ? $codigo : null];
        }
    }

    public function verificarMostrar(Request $request)
    {
        $u = $request->user();
        if (! $u->esCliente() || $u->email_verified_at) {
            return redirect()->route('dashboard');
        }

        return view('auth.verificar', ['user' => $u, 'espera' => Verificacion::puedeReenviar($u)]);
    }

    public function verificarGuardar(Request $request)
    {
        $request->validate(['codigo' => ['required', 'string', 'max:10']]);
        $u = $request->user();

        if ($error = Verificacion::comprobar($u, (string) $request->input('codigo'))) {
            Actividad::registrar('verificacion_fallida', $u->email);

            return redirect()->to(Navegacion::formulario($request))->withErrors(['codigo' => $error]);
        }

        Actividad::registrar('correo_verificado', $u->email);

        return redirect()->route('mi-cv.panel')->with('mensaje', '¡Cuenta verificada! Ya puede completar sus datos y descargar su CV.');
    }

    public function reenviar(Request $request)
    {
        $u = $request->user();
        if ($u->email_verified_at) {
            return redirect()->route('dashboard');
        }
        if ($falta = Verificacion::puedeReenviar($u)) {
            return redirect()->to(Navegacion::formulario($request))->withErrors(['codigo' => "Espere $falta segundos para pedir otro código."]);
        }
        $r = Verificacion::enviar($u);

        return redirect()->to(Navegacion::formulario($request))->with($this->flashEnvio($r));
    }

    protected function flashEnvio(array $r): array
    {
        if ($r['enviado']) {
            return ['mensaje' => 'Le enviamos un código de 6 dígitos a su correo. Revise también la carpeta de spam.'];
        }

        return ['aviso_correo' => $r['error'], 'codigo_debug' => $r['codigo_debug']];
    }

    /** «+506» y «8888-7777» → «+50688887777». Si escribió el número con «+», se respeta. */
    public static function armarTelefono(string $codigo, string $numero): string
    {
        $numero = trim($numero);
        $digitos = preg_replace('/\D/', '', $numero);
        if (str_starts_with($numero, '+') || str_starts_with($numero, '00')) {
            return '+'.ltrim($digitos, '0');
        }
        $cod = preg_replace('/\D/', '', $codigo);
        if ($cod !== '' && str_starts_with($digitos, $cod) && strlen($digitos) > 8) {
            $digitos = substr($digitos, strlen($cod)); // ya traía el código del país
        }

        return '+'.$cod.ltrim($digitos, '0');
    }

    protected function usuarioLibre(string $email): string
    {
        $base = Str::upper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', Str::before($email, '@')) ?: 'CLIENTE', 24, ''));
        $u = $base;
        while (User::where('usuario', $u)->exists()) {
            $u = $base.random_int(10, 9999);
        }

        return $u;
    }
}
