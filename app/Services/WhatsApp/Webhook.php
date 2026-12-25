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
                    // Coexistencia (la app WhatsApp Business del celular sigue funcionando):
                    'smb_message_echoes' => $this->ecos($v, $cuenta),
                    'smb_app_state_sync' => $this->contactosCelular($v),
                    'history' => $this->historial($v, $cuenta),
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
        // Una reacción va pegada al mensaje, no es un mensaje nuevo (vacía = la quitó).
        if ($tipo === 'reaction' && ($a = Mensaje::where('contacto_id', $k->id)->where('wamid', $m['reaction']['message_id'] ?? '')->first())) {
            Mensajeria::anotarReaccion($a, 'el', $m['reaction']['emoji'] ?? null);

            return;
        }
        [$cuerpo, $datos] = $this->contenido($m, $tipo);
        if (isset($m['context']['id'])) {
            $datos['responde_a'] = $m['context']['id'];
        }
        $nuevo = Mensaje::create([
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
        if ($k->archivado) {
            $k->archivado = false; // vuelve a la bandeja cuando el cliente escribe
        }
        $k->save();
        // ¿Tenía mensajes esperando el «Ver mensaje»? Salen después de contestarle a Meta.
        if ($tipo !== 'reaction' && Mensaje::where('contacto_id', $k->id)->where('estado', 'esperando')->exists()) {
            $contactoId = $k->id;
            app()->terminating(function () use ($contactoId) {
                if ($c = Contacto::find($contactoId)) {
                    app(Mensajeria::class)->entregarEnEspera($c);
                }
            });
        }
        // ¿El jefe de una recicladora tocó «Ver mensajes» en el aviso de la tarde? Se le mandan los textos del día.
        if (str_starts_with((string) ($datos['payload'] ?? ''), 'rec:')
            || (in_array($tipo, ['text', 'button', 'interactive'], true) && \App\Models\Reciclaje\Aviso::withoutGlobalScopes()->where('tipo', 'resumen')
                ->where('estado', 'esperando')->where('referencia', 'wa:'.$k->wa_id)->where('created_at', '>=', now()->subDays(3))->exists())) {
            $id = $nuevo->id;
            app()->terminating(function () use ($id) {
                if ($m = Mensaje::with('contacto')->find($id)) {
                    app(\App\Services\Reciclaje\Avisos::class)->alResponder($m);
                }
            });
        }
        // ¿Respondió «Sí» a un aviso de CV o tarjeta? El documento se genera después de contestarle a Meta.
        if (str_starts_with((string) ($datos['payload'] ?? ''), 'micv:')
            || (in_array($tipo, ['text', 'button', 'interactive'], true) && $k->entregas()->where('estado', 'esperando')->exists())) {
            $id = $nuevo->id;
            app()->terminating(function () use ($id) {
                if ($m = Mensaje::with('contacto')->find($id)) {
                    app(Entregas::class)->alRecibir($m);
                }
            });
        }
    }

    /** @return array{0:?string, 1:array} */
    private function contenido(array $m, string $tipo): array
    {
        return match ($tipo) {
            'text' => [$m['text']['body'] ?? '', []],
            'image', 'video', 'audio', 'document', 'sticker' => [$m[$tipo]['caption'] ?? null, array_filter([
                'media_id' => $m[$tipo]['id'] ?? null, 'mime' => $m[$tipo]['mime_type'] ?? null, 'nombre' => $m[$tipo]['filename'] ?? null, 'voz' => $m[$tipo]['voice'] ?? null,
            ])],
            'button' => [$m['button']['text'] ?? '', array_filter(['payload' => $m['button']['payload'] ?? null])],
            'interactive' => [$m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '',
                array_filter(['payload' => $m['interactive']['button_reply']['id'] ?? $m['interactive']['list_reply']['id'] ?? null])],
            'location' => [trim(($m['location']['name'] ?? 'Ubicación').' '.($m['location']['address'] ?? '')), ['lat' => $m['location']['latitude'] ?? null, 'lng' => $m['location']['longitude'] ?? null]],
            'contacts' => ['Contacto: '.($m['contacts'][0]['name']['formatted_name'] ?? ''), []],
            'reaction' => ['Reaccionó '.($m['reaction']['emoji'] ?? ''), ['a' => $m['reaction']['message_id'] ?? null]],
            default => ['(Tipo de mensaje que WhatsApp no comparte con la API)', []],
        };
    }

    /** Mensajes que usted mandó desde el celular: aparecen también en el sistema. */
    private function ecos(array $v, Cuenta $cuenta): void
    {
        if (!$this->esMiNumero($v, $cuenta)) {
            return;
        }
        foreach ($v['message_echoes'] ?? [] as $m) {
            $para = preg_replace('/\D/', '', (string) ($m['to'] ?? ''));
            if ($para !== '') {
                $this->guardarSuelto($m, $para, 'out', 'enviado', ['desde_celular' => true]);
            }
        }
    }

    /** Contactos guardados en el celular: se usa el nombre con que usted los guardó. */
    private function contactosCelular(array $v): void
    {
        foreach ($v['state_sync'] ?? [] as $x) {
            if (($x['type'] ?? '') !== 'contact' || empty($x['contact']['phone_number'])) {
                continue;
            }
            $wa = preg_replace('/\D/', '', (string) $x['contact']['phone_number']);
            if (strlen($wa) < 8) {
                continue;
            }
            $k = Contacto::firstOrCreate(['wa_id' => $wa]);
            $nombre = trim((string) ($x['contact']['full_name'] ?? $x['contact']['first_name'] ?? ''));
            $k->nombre_celular = ($x['action'] ?? 'add') === 'remove' ? null : ($nombre !== '' ? mb_substr($nombre, 0, 150) : $k->nombre_celular);
            if (!$k->cliente_id && ($c = Mensajeria::clientePorWaId($wa))) {
                $k->cliente_id = $c->id;
            }
            $k->save();
        }
    }

    /** Historial de chats del celular (llega por partes después de que usted acepta compartirlo). */
    private function historial(array $v, Cuenta $cuenta): void
    {
        if (!$this->esMiNumero($v, $cuenta)) {
            return;
        }
        $yo = $cuenta->numeroDigitos() ?: preg_replace('/\D/', '', (string) ($v['metadata']['display_phone_number'] ?? ''));
        foreach ($v['history'] ?? [] as $h) {
            if (!empty($h['errors'])) {
                $cuenta->update(['historial_estado' => ((int) ($h['errors'][0]['code'] ?? 0)) === 2593109
                    ? 'En el celular se eligió no compartir el historial de chats.'
                    : 'Meta no pudo traer el historial: '.mb_substr((string) ($h['errors'][0]['title'] ?? ''), 0, 150)]);

                continue;
            }
            foreach ($h['threads'] ?? [] as $hilo) {
                $otro = preg_replace('/\D/', '', (string) ($hilo['id'] ?? ''));
                foreach ($hilo['messages'] ?? [] as $m) {
                    $de = preg_replace('/\D/', '', (string) ($m['from'] ?? ''));
                    $mio = $de !== '' && $de === $yo;
                    $con = $mio ? (preg_replace('/\D/', '', (string) ($m['to'] ?? '')) ?: $otro) : ($de ?: $otro);
                    if ($con === '' || $con === $yo) {
                        continue;
                    }
                    $st = strtolower((string) ($m['history_context']['status'] ?? ''));
                    $estado = $mio ? (['read' => 'leido', 'played' => 'leido', 'delivered' => 'entregado', 'error' => 'fallido'][$st] ?? 'enviado') : 'recibido';
                    $this->guardarSuelto($m, $con, $mio ? 'out' : 'in', $estado, ['historial' => true]);
                }
            }
            $progreso = $h['metadata']['progress'] ?? null;
            if ($progreso !== null) {
                $cuenta->update(['historial_progreso' => min(100, (int) $progreso), 'historial_estado' => (int) $progreso >= 100 ? 'Historial completo.' : 'Trayendo el historial del celular…']);
            }
        }
    }

    /** Guarda un mensaje del celular o del historial (sin contar como no leído ni abrir las 24 h). */
    private function guardarSuelto(array $m, string $wa, string $direccion, string $estado, array $extra): void
    {
        $wamid = (string) ($m['id'] ?? '');
        if ($wamid === '' || Mensaje::where('wamid', $wamid)->exists()) {
            return;
        }
        $k = Contacto::firstOrCreate(['wa_id' => $wa]);
        if (!$k->cliente_id && ($c = Mensajeria::clientePorWaId($wa))) {
            $k->update(['cliente_id' => $c->id]);
        }
        $tipo = (string) ($m['type'] ?? 'unsupported');
        [$cuerpo, $datos] = $this->contenido($m, $tipo);
        $cuando = isset($m['timestamp']) ? Carbon::createFromTimestamp((int) $m['timestamp']) : now();
        Mensaje::create([
            'contacto_id' => $k->id, 'direccion' => $direccion, 'tipo' => $tipo, 'cuerpo' => $cuerpo, 'datos' => ($datos + $extra) ?: null,
            'wamid' => $wamid, 'estado' => $estado, 'enviado_en' => $cuando,
        ]);
        if (!$k->ultimo_mensaje_en || $cuando->gt($k->ultimo_mensaje_en)) {
            $k->update(['ultimo_mensaje_en' => $cuando]);
        }
    }

    private function esMiNumero(array $v, Cuenta $cuenta): bool
    {
        $phone = $v['metadata']['phone_number_id'] ?? null;

        return !$phone || !$cuenta->phone_number_id || $phone === $cuenta->phone_number_id;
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
