<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsApp\Cuenta;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente de la API oficial de WhatsApp (Cloud API, graph.facebook.com).
 * Todos los errores de Meta se traducen a mensajes claros en español.
 */
class Api
{
    public const BASE = 'https://graph.facebook.com';

    /** Errores frecuentes de Meta → qué hacer. */
    public const ERRORES = [
        131058 => 'La plantilla «hello_world» es de ejemplo y Meta solo la deja salir desde los números de prueba. Cree su propia plantilla y espere la aprobación.',
        131047 => 'Pasaron más de 24 horas desde el último mensaje del cliente: solo se le puede escribir con una plantilla aprobada.',
        131026 => 'No se pudo entregar: el número no tiene WhatsApp, no aceptó las condiciones nuevas o bloqueó al negocio.',
        131030 => 'Ese número no está en la lista de números de prueba de Meta (agréguelo en el panel de Meta o use su número real).',
        131031 => 'Meta bloqueó la cuenta de WhatsApp Business. Revise el Administrador de WhatsApp.',
        131042 => 'Hay un problema con el método de pago de la cuenta de WhatsApp Business.',
        131049 => 'Meta no entregó el mensaje para cuidar la experiencia del cliente (demasiados mensajes de promoción). Intente más adelante.',
        131050 => 'El cliente pidió no recibir mensajes de promoción de este negocio.',
        131056 => 'Se enviaron demasiados mensajes seguidos a ese número. Espere un momento.',
        130429 => 'Se alcanzó el límite de envíos por segundo. Intente de nuevo en un momento.',
        131051 => 'Tipo de mensaje no admitido.',
        131052 => 'No se pudo descargar el archivo que envió el cliente.',
        131053 => 'No se pudo subir el archivo: formato o tamaño no aceptado por WhatsApp.',
        132000 => 'La cantidad de datos no coincide con las variables de la plantilla.',
        132001 => 'La plantilla no existe en ese idioma o todavía no está aprobada.',
        132005 => 'El texto de la plantilla con los datos es demasiado largo.',
        132007 => 'El contenido no cumple las políticas de WhatsApp.',
        132012 => 'Los datos de la plantilla no tienen el formato correcto.',
        132015 => 'La plantilla está pausada por baja calidad.',
        132016 => 'La plantilla fue desactivada por baja calidad.',
        133010 => 'El número no está registrado en la API de WhatsApp. Vuelva a vincularlo.',
        190 => 'La llave de acceso de Meta venció o fue revocada. Vuelva a vincular WhatsApp.',
        200 => 'La app de Meta no tiene permiso para esta acción (revise los permisos whatsapp_business_messaging y whatsapp_business_management).',
        10 => 'La app de Meta no tiene permiso para esta acción.',
        100 => 'Meta rechazó los datos enviados.',
        368 => 'Meta bloqueó temporalmente esta cuenta por posible abuso.',
        80007 => 'Se alcanzó el límite de consultas a Meta. Espere un momento.',
    ];

    public function __construct(private ?Cuenta $cuenta = null)
    {
    }

    public function cuenta(): Cuenta
    {
        return $this->cuenta ??= Cuenta::actual();
    }

    private function url(string $ruta): string
    {
        return self::BASE.'/'.($this->cuenta()->version ?: 'v26.0').'/'.ltrim($ruta, '/');
    }

    /** Sin conexión con Meta → error claro (no una excepción técnica). */
    private function llamar(\Closure $f): Response
    {
        try {
            return $f();
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new ErrorMeta('No se pudo conectar con Meta (graph.facebook.com). Revise la conexión a internet del servidor.', 0, $e->getMessage());
        } catch (\Illuminate\Http\Client\RequestException $e) {
            return $e->response; // se revisa abajo y se explica en español
        }
    }

    public function get(string $ruta, array $query = [], ?string $token = null): array
    {
        return $this->revisar($this->llamar(fn () => Http::withToken($token ?? $this->token())->timeout(25)->retry(2, 400, throw: false)->get($this->url($ruta), $query)));
    }

    public function post(string $ruta, array $datos = [], ?string $token = null): array
    {
        return $this->revisar($this->llamar(fn () => Http::withToken($token ?? $this->token())->timeout(30)->asJson()->post($this->url($ruta), $datos)));
    }

    public function postForm(string $ruta, array $datos = [], ?string $token = null): array
    {
        return $this->revisar($this->llamar(fn () => Http::withToken($token ?? $this->token())->timeout(30)->asForm()->post($this->url($ruta), $datos)));
    }

    public function delete(string $ruta, array $query = [], ?string $token = null): array
    {
        return $this->revisar($this->llamar(fn () => Http::withToken($token ?? $this->token())->timeout(25)->delete($this->url($ruta).'?'.http_build_query($query))));
    }

    /** Sube un archivo para enviarlo (válido 30 días en Meta). Devuelve el id del archivo. */
    public function subirArchivo(string $ruta, string $mime, string $nombre): string
    {
        $c = $this->cuenta();
        $r = $this->revisar($this->llamar(fn () => Http::withToken($this->token())->timeout(120)
            ->attach('file', fopen($ruta, 'r'), $nombre, ['Content-Type' => $mime])
            ->post($this->url($c->phone_number_id.'/media'), ['messaging_product' => 'whatsapp', 'type' => $mime])));

        return (string) ($r['id'] ?? throw new RuntimeException('Meta no devolvió el archivo subido.'));
    }

    /** Descarga un archivo que mandó el cliente. @return array{bytes:string, mime:string} */
    public function descargarArchivo(string $mediaId): array
    {
        $info = $this->get($mediaId);
        $url = $info['url'] ?? null;
        if (!$url || !str_starts_with($url, 'https://')) {
            throw new RuntimeException('Meta no devolvió el archivo.');
        }
        $r = $this->llamar(fn () => Http::withToken($this->token())->timeout(120)->get($url));
        if (!$r->successful()) {
            throw new RuntimeException('No se pudo descargar el archivo del cliente.');
        }

        return ['bytes' => $r->body(), 'mime' => (string) ($info['mime_type'] ?? $r->header('Content-Type'))];
    }

    /** Subida «reanudable» (para el ejemplo de encabezado de una plantilla con documento). Devuelve el «handle». */
    public function subidaReanudable(string $ruta, string $mime, string $nombre): string
    {
        $c = $this->cuenta();
        if (!$c->app_id) {
            throw new RuntimeException('Para plantillas con documento o imagen falta el «ID de la app» de Meta en la conexión.');
        }
        $s = $this->revisar($this->llamar(fn () => Http::timeout(30)->post($this->url($c->app_id.'/uploads').'?'.http_build_query([
            'file_name' => $nombre, 'file_length' => filesize($ruta), 'file_type' => $mime, 'access_token' => $this->token(),
        ]))));
        $id = $s['id'] ?? throw new RuntimeException('Meta no abrió la subida.');
        $r = $this->revisar($this->llamar(fn () => Http::withHeaders(['Authorization' => 'OAuth '.$this->token(), 'file_offset' => '0'])->timeout(120)
            ->withBody(file_get_contents($ruta), 'application/octet-stream')->post($this->url($id))));

        return (string) ($r['h'] ?? throw new RuntimeException('Meta no devolvió el archivo de ejemplo.'));
    }

    public function token(): string
    {
        return (string) ($this->cuenta()->token ?: throw new RuntimeException('WhatsApp no está vinculado.'));
    }

    public function tokenApp(): string
    {
        $c = $this->cuenta();
        if (!$c->app_id || !$c->app_secret) {
            throw new RuntimeException('Falta el ID y la clave secreta de la app de Meta.');
        }

        return $c->app_id.'|'.$c->app_secret;
    }

    public function revisar(Response $r): array
    {
        $j = $r->json() ?? [];
        if ($r->successful() && !isset($j['error'])) {
            return is_array($j) ? $j : [];
        }
        $e = $j['error'] ?? [];
        $codigo = (int) ($e['code'] ?? 0);
        $sub = (int) ($e['error_subcode'] ?? 0);
        $msg = self::ERRORES[$codigo] ?? self::ERRORES[$sub] ?? null;
        $detalle = trim((string) ($e['error_user_msg'] ?? $e['error_data']['details'] ?? $e['message'] ?? ''));
        if (!$msg) {
            $msg = $r->status() >= 500 ? 'Meta no respondió. Intente de nuevo en unos minutos.' : 'Meta rechazó la solicitud';
            $msg .= $detalle ? ': '.$detalle : '.';
        }
        throw new ErrorMeta($msg, $codigo, $detalle);
    }

    public static function mensajeError(int $codigo, string $detalle = ''): string
    {
        return self::ERRORES[$codigo] ?? ('WhatsApp no pudo entregar el mensaje'.($detalle ? ': '.$detalle : '.'));
    }
}
