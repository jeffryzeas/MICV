<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Models\WhatsApp\Cuenta;
use App\Services\WhatsApp\Webhook;
use Illuminate\Http\Request;

/** Dirección pública a la que Meta envía los mensajes de los clientes y los estados. */
class WebhookController extends Controller
{
    /** Meta comprueba el webhook con el token de verificación. */
    public function verificar(Request $r)
    {
        $c = Cuenta::actual();
        if ($r->query('hub_mode') === 'subscribe' && hash_equals($c->verify_token, (string) $r->query('hub_verify_token'))) {
            return response((string) $r->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
        }

        return response('Token no válido', 403);
    }

    public function recibir(Request $r, Webhook $w)
    {
        $cuerpo = $r->getContent();
        if (!Webhook::firmaValida($cuerpo, $r->header('X-Hub-Signature-256'), Cuenta::actual())) {
            return response('Firma no válida', 401);
        }
        $datos = json_decode($cuerpo, true);
        if (is_array($datos)) {
            try {
                $w->procesar($datos);
            } catch (\Throwable $e) {
                report($e); // se responde 200 igual: si no, Meta reintenta durante horas
            }
        }

        return response('OK', 200);
    }
}
