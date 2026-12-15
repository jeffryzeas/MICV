<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsApp\Contacto;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Mensaje;
use App\Models\WhatsApp\Plantilla;
use Illuminate\Support\Carbon;

/** Lo que Meta avisa: mensajes que llegan, estados (entregado, leído…), plantillas y calidad del número. */
class Webhook
{
    private const ORDEN = ['pendiente' => 0, 'enviado' => 1, 'entregado' => 2, 'leido' => 3];

    private const BAJA = ['baja', 'stop', 'alto', 'no mas', 'no mas mensajes', 'cancelar', 'darme de baja', 'unsubscribe'];

    private const ALTA = ['alta', 'start', 'reanudar', 'suscribirme'];

    public static function firmaValida(string $cuerpo, ?string $firma, Cuenta $c): bool
    {
        if (!$c->app_secret) {
            return true; // conexión manual sin clave de la app: no hay con qué comprobar
        }
        if (!$firma || !str_starts_with($firma, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $cuerpo, $c->app_secret), $firma);
    }

    public function procesar(array $p): void
    {
        if (($p['object'] ?? '') !== 'whatsapp_business_account') {
            return;
        }
        $cuenta = Cuenta::actual();
        $cuenta->update(['webhook_recibido_en' => now()]);
        foreach ($p['entry'] ?? [] as $entrada) {
            foreach ($entrada['changes'] ?? [] as $cambio) {
                $v = $cambio['value'] ?? [];
                match ($cambio['field'] ?? '') {
                    'messages' => $this->mensajes($v, $cuenta),
                    'message_template_status_update' => $this->plantilla($v),
                    'phone_number_quality_update' => $cuenta->update(array_filter(['calidad' => $v['event'] ?? null, 'limite_mensajes' => $v['current_limit'] ?? null])),
                    'account_update' => $this->cuenta($v, $cuenta),
                    default => null,
                };
            }
        }
    }

    private function mensajes(array $v, Cuenta $cuenta): void
    {
        // Solo lo del número vinculado.
        $phone = $v['metadata']['phone_number_id'] ?? null;
        if ($phone && $cuenta->phone_number_id && $phone !== $cuenta->phone_number_id) {
            return;
        }
        $perfiles = collect($v['contacts'] ?? [])->mapWithKeys(fn ($c) => [(string) ($c['wa_id'] ?? '') => $c['profile']['name'] ?? null]);
        foreach ($v['messages'] ?? [] as $m) {
            $this->entrante($m, $perfiles[$m['from'] ?? ''] ?? null);
        }
        foreach ($v['statuses'] ?? [] as $s) {
            $this->estado($s);
        }
    }

    private function entrante(array $m, ?string $perfil): void
    {
        $de = preg_replace('/\D/', '', (string) ($m['from'] ?? ''));
        $wamid = (string) ($m['id'] ?? '');
        if ($de === '' || $wamid === '' || Mensaje::where('wamid', $wamid)->exists()) {
            return; // Meta puede repetir un aviso
        }
        $k = Contacto::firstOrCreate(['wa_id' => $de]);
        if (!$k->cliente_id && ($c = Mensajeria::clientePorWaId($de))) {
            $k->cliente_id = $c->id;
        }
        $cuando = isset($m['timestamp']) ? Carbon::createFromTimestamp((int) $m['timestamp']) : now();
        $tipo = (string) ($m['type'] ?? 'unsupported');
        [$cuerpo, $datos] = $this->contenido($m, $tipo);
        if (isset($m['context']['id'])) {
            $datos['responde_a'] = $m['context']['id'];
        }
        Mensaje::create([
            'contacto_id' => $k->id, 'direccion' => 'in', 'tipo' => $tipo, 'cuerpo' => $cuerpo, 'datos' => $datos ?: null,
            'wamid' => $wamid, 'estado' => 'recibido', 'enviado_en' => $cuando,
        ]);
        $k->fill([
            'nombre_perfil' => $perfil ? mb_substr($perfil, 0, 150) : $k->nombre_perfil,
            'ultimo_mensaje_en' => $cuando,
            'no_leidos' => $k->no_leidos + 1,
        ]);
        // Cualquier mensaje del cliente (no una reacción) abre la ventana de 24 h.
        if ($tipo !== 'reaction' && (!$k->ultimo_entrante_en || $cuando->gt($k->ultimo_entrante_en))) {
            $k->ultimo_entrante_en = $cuando;
        }
        $plano = \App\Services\ImportarCv\Analizador::plano((string) $cuerpo);
        if (in_array($plano, self::BAJA, true)) {
            $k->no_contactar = true;
        } elseif (in_array($plano, self::ALTA, true)) {
            $k->no_contactar = false;
        }
        $k->save();
    }

    /** @return array{0:?string, 1:array} */
    private function contenido(array $m, string $tipo): array
    {
        return match ($tipo) {
            'text' => [$m['text']['body'] ?? '', []],
            'image', 'video', 'audio', 'document', 'sticker' => [$m[$tipo]['caption'] ?? null, array_filter([
                'media_id' => $m[$tipo]['id'] ?? null, 'mime' => $m[$tipo]['mime_type'] ?? null, 'nombre' => $m[$tipo]['filename'] ?? null, 'voz' => $m[$tipo]['voice'] ?? null,
            ])],
            'button' => [$m['button']['text'] ?? '', []],
            'interactive' => [$m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '', []],
            'location' => [trim(($m['location']['name'] ?? 'Ubicación').' '.($m['location']['address'] ?? '')), ['lat' => $m['location']['latitude'] ?? null, 'lng' => $m['location']['longitude'] ?? null]],
            'contacts' => ['Contacto: '.($m['contacts'][0]['name']['formatted_name'] ?? ''), []],
            'reaction' => ['Reaccionó '.($m['reaction']['emoji'] ?? ''), ['a' => $m['reaction']['message_id'] ?? null]],
            default => ['(Tipo de mensaje que WhatsApp no comparte con la API)', []],
        };
    }

    private function estado(array $s): void
    {
        $m = Mensaje::where('wamid', (string) ($s['id'] ?? ''))->first();
        if (!$m) {
            return;
        }
        $nuevo = ['sent' => 'enviado', 'delivered' => 'entregado', 'read' => 'leido', 'failed' => 'fallido'][$s['status'] ?? ''] ?? null;
        if (!$nuevo) {
            return;
        }
        if ($nuevo === 'fallido') {
            $e = $s['errors'][0] ?? [];
            $m->update(['estado' => 'fallido', 'error' => mb_substr(Api::mensajeError((int) ($e['code'] ?? 0), (string) ($e['error_data']['details'] ?? $e['title'] ?? '')), 0, 500)]);

            return;
        }
        // Los avisos pueden llegar desordenados: nunca se retrocede (leído no vuelve a entregado).
        if ((self::ORDEN[$nuevo] ?? 0) > (self::ORDEN[$m->estado] ?? -1) || $m->estado === 'fallido') {
            $m->update(['estado' => $nuevo]);
        }
    }

    private function plantilla(array $v): void
    {
        $p = Plantilla::where('meta_id', (string) ($v['message_template_id'] ?? ''))->first()
            ?? Plantilla::where('nombre', $v['message_template_name'] ?? '')->where('idioma', $v['message_template_language'] ?? 'es')->first();
        if ($p && !empty($v['event'])) {
            $motivo = $v['reason'] ?? null;
            $p->update(['estado' => strtoupper($v['event']), 'motivo' => $motivo && $motivo !== 'NONE' ? mb_substr($motivo, 0, 500) : null]);
        }
    }

    private function cuenta(array $v, Cuenta $c): void
    {
        $evento = $v['event'] ?? '';
        if (in_array($evento, ['ACCOUNT_DELETED', 'PARTNER_REMOVED', 'DISABLED_UPDATE'], true) && ($v['ban_info']['waba_ban_state'] ?? null) !== 'SCHEDULE_FOR_DISABLE') {
            $c->update(['ultimo_error' => 'Meta avisó: '.$evento.'. Revise el Administrador de WhatsApp.']);
        }
    }
}
