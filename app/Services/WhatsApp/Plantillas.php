<?php

namespace App\Services\WhatsApp;

use App\Models\Actividad;
use App\Models\WhatsApp\Plantilla;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/** Plantillas de mensaje: se crean aquí, Meta las revisa y aprueba, y quedan listas para usar. */
class Plantillas
{
    public const IDIOMAS = ['es' => 'Español', 'es_MX' => 'Español (México)', 'es_ES' => 'Español (España)', 'es_AR' => 'Español (Argentina)', 'en_US' => 'Inglés (EE. UU.)', 'en' => 'Inglés'];

    public function __construct(private Api $api)
    {
    }

    /** Trae de Meta todas las plantillas con su estado. */
    public function sincronizar(): int
    {
        $waba = $this->api->cuenta()->waba_id ?: throw new RuntimeException('WhatsApp no está vinculado.');
        $vistas = [];
        $despues = null;
        $vueltas = 0;
        do {
            $r = $this->api->get($waba.'/message_templates', array_filter(['fields' => 'id,name,language,status,category,components,rejected_reason', 'limit' => 100, 'after' => $despues]));
            foreach ($r['data'] ?? [] as $t) {
                $vistas[] = $this->guardar($t)->id;
            }
            $despues = $r['paging']['cursors']['after'] ?? null;
            $hayMas = !empty($r['paging']['next']);
        } while ($hayMas && $despues && ++$vueltas < 20);
        // Las que ya no existen en Meta se borran aquí.
        Plantilla::whereNotNull('meta_id')->whereNotIn('id', $vistas ?: [0])->delete();

        return count($vistas);
    }

    private function guardar(array $t): Plantilla
    {
        $comp = collect($t['components'] ?? []);
        $head = $comp->firstWhere('type', 'HEADER');
        $body = $comp->firstWhere('type', 'BODY');
        $foot = $comp->firstWhere('type', 'FOOTER');
        $btns = $comp->firstWhere('type', 'BUTTONS');
        $p = Plantilla::where('meta_id', (string) $t['id'])->first()
            ?? Plantilla::where('nombre', $t['name'])->where('idioma', $t['language'] ?? 'es')->first()
            ?? new Plantilla();
        $p->fill([
            'meta_id' => (string) $t['id'], 'nombre' => $t['name'], 'idioma' => $t['language'] ?? 'es',
            'categoria' => $t['category'] ?? 'UTILITY', 'estado' => $t['status'] ?? 'PENDING',
            'encabezado' => $head['format'] ?? 'NONE', 'encabezado_texto' => $head['text'] ?? null,
            'cuerpo' => (string) ($body['text'] ?? ''), 'pie' => $foot['text'] ?? null,
            'botones' => $btns['buttons'] ?? null,
            'motivo' => ($t['rejected_reason'] ?? 'NONE') !== 'NONE' ? ($t['rejected_reason'] ?? null) : null,
        ]);
        $p->variables ??= [];
        if ($p->nombre === Plantilla::SISTEMA['aviso'] && !$p->variables) {
            $p->variables = [1 => 'primer_nombre', 2 => 'negocio', 3 => 'libre'];
        }
        if (!$p->variables) {
            $p->variables = $p->nombre === Plantilla::SISTEMA['saludo'] ? [1 => 'primer_nombre', 2 => 'saludo', 3 => 'negocio']
                : (collect(PlantillasSugeridas::todas())->firstWhere('datos.nombre', $p->nombre)['datos']['variables'] ?? $p->variables);
        }
        $p->save();

        return $p;
    }

    /** Crea la plantilla en Meta (queda «En revisión»; Meta suele responder en minutos). */
    public function crear(array $d, ?UploadedFile $ejemplo = null): Plantilla
    {
        $waba = $this->api->cuenta()->waba_id ?: throw new RuntimeException('WhatsApp no está vinculado.');
        $n = 0;
        preg_match_all('/\{\{(\d+)\}\}/', $d['cuerpo'], $m);
        $nums = array_map('intval', $m[1]);
        if ($nums && (min($nums) !== 1 || count(array_unique($nums)) !== max($nums))) {
            throw new RuntimeException('Las variables deben ir en orden: {{1}}, {{2}}, {{3}}…');
        }
        if (preg_match('/^\s*\{\{\d+\}\}|\{\{\d+\}\}\s*$/u', $d['cuerpo'])) {
            throw new RuntimeException('Meta no acepta que el mensaje empiece o termine con una variable: agregue texto antes o después.');
        }
        $n = $nums ? max($nums) : 0;
        $componentes = [];
        $enc = $d['encabezado'] ?? 'NONE';
        if ($enc === 'TEXT' && !empty($d['encabezado_texto'])) {
            $componentes[] = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $d['encabezado_texto']];
        } elseif (in_array($enc, ['DOCUMENT', 'IMAGE'], true)) {
            if (!$ejemplo) {
                throw new RuntimeException('Meta pide un archivo de ejemplo para el encabezado.');
            }
            $h = $this->api->subidaReanudable($ejemplo->getRealPath(), $ejemplo->getMimeType(), $ejemplo->getClientOriginalName());
            $componentes[] = ['type' => 'HEADER', 'format' => $enc, 'example' => ['header_handle' => [$h]]];
        }
        $body = ['type' => 'BODY', 'text' => $d['cuerpo']];
        if ($n) {
            $ejemplos = [];
            for ($i = 1; $i <= $n; $i++) {
                $ejemplos[] = $d['ejemplos'][$i] ?? ('Ejemplo '.$i);
            }
            $body['example'] = ['body_text' => [$ejemplos]];
        }
        $componentes[] = $body;
        if (!empty($d['pie'])) {
            $componentes[] = ['type' => 'FOOTER', 'text' => $d['pie']];
        }
        $botones = [];
        foreach ($d['respuestas'] ?? [] as $b) {
            if (trim((string) $b) !== '') {
                $botones[] = ['type' => 'QUICK_REPLY', 'text' => mb_substr(trim($b), 0, 25)];
            }
        }
        if (!empty($d['boton_url_texto']) && !empty($d['boton_url'])) {
            $botones[] = ['type' => 'URL', 'text' => mb_substr($d['boton_url_texto'], 0, 25), 'url' => $d['boton_url']];
        }
        if ($botones) {
            $componentes[] = ['type' => 'BUTTONS', 'buttons' => $botones];
        }
        $r = $this->api->post($waba.'/message_templates', [
            'name' => $d['nombre'], 'language' => $d['idioma'], 'category' => $d['categoria'], 'components' => $componentes,
        ]);
        $p = Plantilla::updateOrCreate(['nombre' => $d['nombre'], 'idioma' => $d['idioma']], [
            'meta_id' => (string) ($r['id'] ?? ''), 'categoria' => $r['category'] ?? $d['categoria'], 'estado' => $r['status'] ?? 'PENDING',
            'encabezado' => $enc, 'encabezado_texto' => $enc === 'TEXT' ? ($d['encabezado_texto'] ?? null) : null,
            'cuerpo' => $d['cuerpo'], 'pie' => $d['pie'] ?? null, 'botones' => $botones ?: null,
            'variables' => array_filter($d['variables'] ?? [], fn ($v, $k) => $k >= 1 && $k <= $n, ARRAY_FILTER_USE_BOTH), 'motivo' => null,
        ]);
        Actividad::registrar('whatsapp_plantilla', $p->nombre);

        return $p;
    }

    /**
     * Crea en Meta las plantillas que usa el sistema solo:
     *  - codigo: código para iniciar sesión (categoría Autenticación, botón «Copiar código»).
     *  - aviso: «Tiene listo su CV / su tarjeta. ¿Desea recibirlo?» con los botones Sí y No.
     */
    public function crearDelSistema(string $cual): Plantilla
    {
        $waba = $this->api->cuenta()->waba_id ?: throw new RuntimeException('WhatsApp no está vinculado.');
        $nombre = Plantilla::SISTEMA[$cual] ?? throw new RuntimeException('Plantilla desconocida.');
        if ($cual === 'codigo') {
            $componentes = [
                ['type' => 'BODY', 'add_security_recommendation' => true],
                ['type' => 'FOOTER', 'code_expiration_minutes' => Acceso::MINUTOS],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'otp_type' => 'COPY_CODE', 'text' => 'Copiar código']]],
            ];
            $datos = ['categoria' => 'AUTHENTICATION', 'cuerpo' => '*{{1}}* es su código de verificación. Por su seguridad, no lo comparta.',
                'pie' => 'Este código caduca en '.Acceso::MINUTOS.' minutos.', 'botones' => [['type' => 'URL', 'text' => 'Copiar código']], 'variables' => []];
            $extra = ['message_send_ttl_seconds' => Acceso::MINUTOS * 60];
        } elseif ($cual === 'rec_resumen') {
            // Reporte diario al jefe: solo texto. Meta no deja mandar mensajes largos sin plantilla,
            // así que primero llega este aviso y al tocar «Ver mensajes» se envían los mismos textos de «Mensajes / SMS».
            $cuerpo = 'Buenas tardes {{1}}. Ya están listos los mensajes del día {{2}} de {{3}}. Toque «Ver mensajes» y se los enviamos por este chat.';
            $botones = [['type' => 'QUICK_REPLY', 'text' => 'Ver mensajes']];
            $componentes = [
                ['type' => 'BODY', 'text' => $cuerpo, 'example' => ['body_text' => [['Berny', 'lunes 21 de diciembre', 'Reciclaje de Envases']]]],
                ['type' => 'FOOTER', 'text' => 'Mensaje automático de MiCV'],
                ['type' => 'BUTTONS', 'buttons' => $botones],
            ];
            $datos = ['categoria' => 'UTILITY', 'cuerpo' => $cuerpo, 'pie' => 'Mensaje automático de MiCV', 'botones' => $botones,
                'variables' => [1 => 'libre', 2 => 'libre', 3 => 'libre']];
            $extra = [];
        } elseif ($cual === 'saludo') {
            // Usted escribe el mensaje que quiera; al cliente le llega primero este aviso y, al tocar «Ver mensaje», el suyo.
            // El saludo ({{2}}) cambia solo según la hora: buenos días, buenas tardes o buenas noches.
            $cuerpo = 'Hola {{1}}, {{2}}. {{3}} tiene un mensaje para usted sobre el servicio que le brindamos. Toque «Ver mensaje» para leerlo por este chat.';
            $botones = [['type' => 'QUICK_REPLY', 'text' => 'Ver mensaje']];
            $componentes = [
                ['type' => 'BODY', 'text' => $cuerpo, 'example' => ['body_text' => [['Ana', 'buenas tardes', 'Mi CV']]]],
                ['type' => 'FOOTER', 'text' => 'Responda BAJA para no recibir más mensajes'],
                ['type' => 'BUTTONS', 'buttons' => $botones],
            ];
            $datos = ['categoria' => 'UTILITY', 'cuerpo' => $cuerpo, 'pie' => 'Responda BAJA para no recibir más mensajes', 'botones' => $botones,
                'variables' => [1 => 'primer_nombre', 2 => 'saludo', 3 => 'negocio']];
            $extra = [];
        } elseif ($cual === 'cumple') {
            // Felicitación de cumpleaños a las personas de los CV (módulo Cumpleaños de MiCV).
            // Sin emojis en el pie (Meta los rechaza ahí); categoría Marketing porque Meta clasifica así las felicitaciones.
            $cuerpo = '¡Feliz cumpleaños, {{1}}! 🎂 De parte de todo el equipo de {{2}} le deseamos un día lleno de alegría, salud y bendiciones. ¡Que cumpla muchos más!';
            $componentes = [
                ['type' => 'BODY', 'text' => $cuerpo, 'example' => ['body_text' => [['Ana', 'Mi CV']]]],
                ['type' => 'FOOTER', 'text' => 'Con cariño, su equipo'],
            ];
            $datos = ['categoria' => 'MARKETING', 'cuerpo' => $cuerpo, 'pie' => 'Con cariño, su equipo', 'botones' => null,
                'variables' => [1 => 'primer_nombre', 2 => 'negocio']];
            $extra = [];
        } else {
            $cuerpo = 'Hola {{1}}, {{2}} tiene listo su {{3}} para enviárselo por este chat. ¿Desea recibirlo ahora?';
            $botones = [['type' => 'QUICK_REPLY', 'text' => 'Sí, enviármelo'], ['type' => 'QUICK_REPLY', 'text' => 'No, gracias']];
            $componentes = [
                ['type' => 'BODY', 'text' => $cuerpo, 'example' => ['body_text' => [['Ana', 'Mi CV', 'currículum (CV)']]]],
                ['type' => 'FOOTER', 'text' => 'Toque un botón para responder.'],
                ['type' => 'BUTTONS', 'buttons' => $botones],
            ];
            $datos = ['categoria' => 'UTILITY', 'cuerpo' => $cuerpo, 'pie' => 'Toque un botón para responder.', 'botones' => $botones,
                'variables' => [1 => 'primer_nombre', 2 => 'negocio', 3 => 'libre']];
            $extra = [];
        }
        try {
            $r = $this->api->post($waba.'/message_templates', ['name' => $nombre, 'language' => 'es', 'category' => $datos['categoria'], 'components' => $componentes] + $extra);
        } catch (RuntimeException $e) {
            // Ya existe en Meta (se creó antes): se trae su estado en vez de fallar.
            if (preg_match('/already exist|ya existe|2388024|2388023/i', $e->getMessage())) {
                $this->sincronizar();
                if ($p = Plantilla::where('nombre', $nombre)->first()) {
                    return $p;
                }
            }
            throw new RuntimeException('Meta no aceptó la plantilla «'.$nombre.'»: '.$e->getMessage(), 0, $e);
        }
        $p = Plantilla::updateOrCreate(['nombre' => $nombre, 'idioma' => 'es'], [
            'meta_id' => (string) ($r['id'] ?? ''), 'categoria' => $r['category'] ?? $datos['categoria'], 'estado' => $r['status'] ?? 'PENDING',
            'encabezado' => $datos['encabezado'] ?? 'NONE', 'encabezado_texto' => null, 'cuerpo' => $datos['cuerpo'], 'pie' => $datos['pie'],
            'botones' => $datos['botones'], 'variables' => $datos['variables'], 'motivo' => null,
        ]);
        Actividad::registrar('whatsapp_plantilla', $p->nombre);

        return $p;
    }

    /** Manda a revisión una plantilla sugerida (o la trae si ya existía en Meta). */
    public function crearSugerida(string $clave): Plantilla
    {
        $s = PlantillasSugeridas::todas()[$clave] ?? throw new RuntimeException('Plantilla desconocida.');
        try {
            return $this->crear($s['datos']);
        } catch (RuntimeException $e) {
            if (preg_match('/already exist|ya existe|2388024|2388023/i', $e->getMessage())) {
                $this->sincronizar();
                if ($p = Plantilla::where('nombre', $s['datos']['nombre'])->first()) {
                    $p->update(['variables' => $s['datos']['variables']]);

                    return $p;
                }
            }
            throw new RuntimeException('«'.$s['titulo'].'»: '.$e->getMessage(), 0, $e);
        }
    }

    public function borrar(Plantilla $p): void
    {
        if ($p->meta_id) {
            $this->api->delete($this->api->cuenta()->waba_id.'/message_templates', ['name' => $p->nombre, 'hsm_id' => $p->meta_id]);
        }
        $p->delete();
    }
}
