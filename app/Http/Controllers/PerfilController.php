<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Services\Verificacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PerfilController extends Controller
{
    public function editar(Request $request)
    {
        $pendiente = $request->session()->get("perfil_wa");

        return view("perfil", [
            "user" => $request->user(),
            "waDisponible" => \App\Services\WhatsApp\Acceso::disponible(),
            "waPendiente" => $pendiente ? \App\Services\WhatsApp\Acceso::bonito($pendiente) : null,
            "waPaises" => \App\Http\Controllers\Auth\WhatsAppLoginController::PAISES,
        ]);
    }

    /** Verificar el número de WhatsApp para poder entrar con un código. Paso 1: enviar el código. */
    public function whatsappEnviar(Request $request, \App\Services\WhatsApp\Acceso $acceso)
    {
        abort_unless(\App\Services\WhatsApp\Acceso::disponible(), 404);
        $d = $request->validate(["codigo_pais" => "required|string|max:5", "numero" => "required|string|max:25"], [], ["numero" => "número de WhatsApp"]);
        $wa = \App\Services\WhatsApp\Mensajeria::waId(str_starts_with(trim($d["numero"]), "+") ? "" : $d["codigo_pais"], $d["numero"]);
        if (!$wa) {
            return back()->withErrors(["wa_numero" => "Escriba un número válido."])->withInput();
        }
        $otro = \App\Models\User::where("whatsapp_hash", \App\Services\WhatsApp\Acceso::huella($wa))->where("id", "!=", $request->user()->id)->exists();
        if ($otro) {
            return back()->withErrors(["wa_numero" => "Ese número ya está verificado en otra cuenta."])->withInput();
        }
        try {
            $acceso->enviarCodigo($request->user(), $wa, "wa_verificar");
        } catch (\RuntimeException $e) {
            return back()->withErrors(["wa_numero" => $e->getMessage()])->withInput();
        }
        $request->session()->put("perfil_wa", $wa);

        return back()->with("mensaje", "Le enviamos un código por WhatsApp. Escríbalo para terminar.");
    }

    /** Paso 2: comprobar el código y guardar el número. */
    public function whatsappVerificar(Request $request)
    {
        $d = $request->validate(["codigo" => "required|string|max:10"]);
        $wa = $request->session()->get("perfil_wa");
        if (!$wa) {
            return back()->withErrors(["wa_codigo" => "Primero pida el código."]);
        }
        $u = $request->user();
        if ($error = \App\Services\WhatsApp\Acceso::comprobar($u, $d["codigo"], "wa_verificar")) {
            return back()->withErrors(["wa_codigo" => $error]);
        }
        $u->forceFill(["whatsapp_telefono" => $wa, "whatsapp_hash" => \App\Services\WhatsApp\Acceso::huella($wa), "whatsapp_verificado_en" => now()])->save();
        $request->session()->forget("perfil_wa");
        Actividad::registrar("whatsapp_verificado", \App\Services\WhatsApp\Acceso::bonito($wa));

        return back()->with("mensaje", "Listo: ya puede entrar con un código por WhatsApp.");
    }

    public function whatsappQuitar(Request $request)
    {
        $request->user()->forceFill(["whatsapp_telefono" => null, "whatsapp_hash" => null, "whatsapp_verificado_en" => null])->save();
        $request->session()->forget("perfil_wa");
        Actividad::registrar("whatsapp_quitado");

        return back()->with("mensaje", "Se quitó el número de WhatsApp de su cuenta.");
    }

    public function actualizar(Request $request)
    {
        $user = $request->user();
        $datos = $request->validate(
            [
                "name" => ["required", "string", "max:150"],
                "email" => [
                    "required",
                    "email",
                    "max:150",
                    Rule::unique("users", "email")->ignore($user->id),
                ],
            ],
            [],
            ["name" => "nombre"],
        );

        $nuevoCorreo = mb_strtolower($datos["email"]);
        $cambioCorreo = $nuevoCorreo !== $user->email;
        // El nombre de un usuario registrado sale de su CV ("Mis datos"): así siempre coinciden.
        $nombre =
            $user->esCliente() && $user->cliente
                ? ($user->cliente->nombreCompleto() ?:
                $datos["name"])
                : $datos["name"];
        $user->update(["name" => $nombre, "email" => $nuevoCorreo]);

        // Un cliente que cambia su correo debe verificarlo de nuevo con un código.
        if ($cambioCorreo && $user->esCliente()) {
            $user->forceFill(["email_verified_at" => null])->save();
            $user->cliente?->update(["correo" => $nuevoCorreo]);
            $r = Verificacion::enviar($user);

            return redirect()
                ->route("verificar.mostrar")
                ->with(
                    $r["enviado"]
                        ? [
                            "mensaje" =>
                                "Le enviamos un código a su nuevo correo para verificarlo.",
                        ]
                        : [
                            "aviso_correo" => $r["error"],
                            "codigo_debug" => $r["codigo_debug"],
                        ],
                );
        }

        return back()->with("mensaje", "Datos actualizados.");
    }

    public function password(Request $request)
    {
        $user = $request->user();
        $request->validate(
            [
                "actual" => ["required"],
                "password" => ["required", "confirmed", Password::min(8)],
            ],
            [],
            ["actual" => "contraseña actual", "password" => "nueva contraseña"],
        );

        if (!Hash::check($request->input("actual"), $user->password)) {
            return back()->withErrors([
                "actual" => "La contraseña actual no es correcta.",
            ]);
        }

        $user->update(["password" => $request->input("password")]);
        DB::table("jz_invitaciones")->where("user_id", $user->id)->delete();
        Actividad::registrar("cambio_password");

        return back()->with("mensaje", "Contraseña cambiada.");
    }
}
