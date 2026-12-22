<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\TelegramCv\EnvioController;
use App\Jobs\EnviarTelegramCv;
use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\TelegramCvEnvio;
use App\Models\WhatsApp\Contacto;
use App\Models\WhatsApp\Cuenta;
use App\Services\CvDatos;
use App\Services\PostulacionPdf;
use App\Services\TelegramCvCliente;
use App\Services\WhatsApp\Entregas;
use App\Support\DestinosCv;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * «Enviar el CV» desde el generador, igual que el correo: con el diseño, colores, foto e idioma elegidos
 * y directo al número registrado (el del propio cliente, o el de la ficha si lo envía el negocio). Sin preguntar nada más.
 */
class CvEnvioController extends Controller
{
    private function opciones(Request $r): array
    {
        return $r->validate([
            'diseno' => ['nullable', Rule::in(array_keys(CvDatos::DISENOS))],
            'paleta' => ['nullable', 'string', 'max:20'],
            'foto' => ['nullable'],
            'idioma' => ['nullable', 'in:es,en'],
        ]) + ['diseno' => Configuracion::actual()->cv()['diseno_defecto'] ?? 'pro'];
    }

    private function permitir(Request $r, Cliente $c): void
    {
        $u = $r->user();
        abort_unless($c->esVisiblePara($u) && ($u->esAdmin() || $u->esCliente()), 403, 'No tiene acceso a este CV.');
    }

    public function whatsapp(Request $r, Cliente $cliente, Entregas $entregas, string $tipo = 'cv')
    {
        abort_if($cliente->esEmpresa(), 404, 'Las empresas son clientes de facturación de su negocio; no tienen CV en MiCV.');
        $tipo = $tipo === 'tarjeta' ? 'tarjeta' : 'cv';
        $doc = $tipo === 'cv' ? 'el CV' : 'la tarjeta';
        $this->permitir($r, $cliente);
        $op = $this->opciones($r);
        if (!Cuenta::actual()->conectada()) {
            return response()->json(['ok' => false, 'mensaje' => 'El WhatsApp del sistema todavía no está vinculado. Avise al administrador.'], 422);
        }
        $wa = DestinosCv::whatsapp($r->user(), $cliente);
        if (!$wa) {
            return response()->json(['ok' => false, 'mensaje' => $r->user()->esCliente() ? 'No tiene un número de WhatsApp registrado. Agréguelo en Mis datos.' : 'Esta persona no tiene número registrado. Agréguelo en sus datos.'], 422);
        }
        $k = Contacto::firstOrCreate(['wa_id' => $wa]);
        if (!$k->cliente_id) {
            $k->update(['cliente_id' => $cliente->id]);
        }
        try {
            $e = $entregas->ofrecer($k, $cliente, $tipo, $op, $r->user());
        } catch (RuntimeException $ex) {
            return response()->json(['ok' => false, 'mensaje' => $ex->getMessage()], 422);
        }
        $num = DestinosCv::bonito($wa);
        [$ok, $txt] = match ($e->estado) {
            'enviado' => [true, "Listo: enviamos {$doc} por WhatsApp al {$num}."],
            'esperando' => [true, "Le llegó un mensaje al {$num} para recibir {$doc}. Al tocar «Sí, enviármelo», le llega solo."],
            default => [false, $e->error ?: 'No se pudo enviar por WhatsApp.'],
        };

        return response()->json(['ok' => $ok, 'mensaje' => $txt, 'estado' => $e->estado], $ok ? 200 : 422);
    }

    public function telegram(Request $r, Cliente $cliente, TelegramCvCliente $telegram, PostulacionPdf $pdf, string $tipo = 'cv')
    {
        abort_if($cliente->esEmpresa(), 404, 'Las empresas son clientes de facturación de su negocio; no tienen CV en MiCV.');
        $tipo = $tipo === 'tarjeta' ? 'tarjeta' : 'cv';
        $this->permitir($r, $cliente);
        $op = $this->opciones($r);
        $tel = DestinosCv::telegram($r->user(), $cliente);
        if (!$tel || !preg_match('/^\+[1-9][0-9]{7,14}$/D', $tel)) {
            return response()->json(['ok' => false, 'mensaje' => $r->user()->esCliente() ? 'No tiene un número registrado. Agréguelo en Mis datos.' : 'Esta persona no tiene número registrado. Agréguelo en sus datos.'], 422);
        }
        $id = (string) Str::uuid();
        $r->merge([
            'telefono' => $tel, 'tipo' => $tipo, 'cliente_id' => $cliente->id, 'confirmar_contacto' => 1,
            'contacto' => mb_substr($cliente->nombreCompleto(), 0, 80),
            'mensaje' => 'Hola '.($cliente->primer_nombre ?: $cliente->nombreCompleto()).', aquí está su '.($tipo === 'cv' ? 'currículum' : 'tarjeta de presentación').'.',
            'diseno' => $op['diseno'], 'idioma' => $op['idioma'] ?? 'es', 'paleta' => $op['paleta'] ?? null,
            'foto' => filter_var($op['foto'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
        ]);
        try {
            app(EnvioController::class)->preparar($r, $telegram, $pdf, true, $id);
        } catch (ValidationException $ex) {
            return response()->json(['ok' => false, 'mensaje' => collect($ex->errors())->flatten()->first() ?: 'No se pudo enviar por Telegram.'], 422);
        }
        $envio = TelegramCvEnvio::find($id);
        if (!$envio) {
            $error = session('errors')?->first() ?: 'No se pudo enviar por Telegram.';
            session()->forget('errors');

            return response()->json(['ok' => false, 'mensaje' => $error], 422);
        }
        try {
            EnviarTelegramCv::dispatch($envio->id);
        } catch (\Throwable) {
            $envio->update(['estado' => 'fallido', 'detalle' => 'No se pudo registrar el envío. Revise el trabajador de Telegram.']);

            return response()->json(['ok' => false, 'mensaje' => 'No se pudo iniciar el envío por Telegram.'], 422);
        }
        Actividad::registrar($tipo.'_telegram', "#{$cliente->id} → {$tel}");

        return response()->json(['ok' => true, 'mensaje' => 'Listo: '.($tipo === 'cv' ? 'el CV' : 'la tarjeta').' va en camino por Telegram al '.DestinosCv::bonito($tel).'.', 'seguimiento' => route('admin.telegram-cv.ver', $envio->id)]);
    }
}
