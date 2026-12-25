<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * Errores del servidor (VPS), no de Mi CV. Solo lee el resumen que deja micv-registro-vps
 * (bin/instalar-registro-vps.sh): la página web no tiene permisos sobre los registros del servidor.
 */
class RegistroVps
{
    private const MAX_BYTES = 6 * 1024 * 1024;

    private const VISTO = 'vps-visto.txt';

    public const CATEGORIAS = [
        'seguridad' => ['Seguridad', 'shield-alert'], 'acceso' => ['Accesos', 'log-in'], 'web' => ['Página web', 'globe'],
        'datos' => ['Base de datos', 'database'], 'micv' => ['Servicios de Mi CV', 'cog'], 'servidor' => ['Servidor', 'server'],
    ];

    public const NIVELES = ['critico' => 'Crítico', 'error' => 'Error', 'aviso' => 'Aviso', 'info' => 'Información'];

    /** Explicación en palabras sencillas: [texto que aparece en el mensaje, qué significa y qué hacer]. */
    private const PISTAS = [
        ['intento fallido de entrar por ssh', 'Alguien (casi siempre un robot) probó contraseñas para entrar a su servidor. Es normal en internet; preocupa si además aparece un acceso que usted no reconoce.'],
        ['entró por ssh', 'Alguien inició sesión en el servidor. Si no fue usted ni alguien de confianza, cambie la contraseña de root de inmediato.'],
        ['out of memory', 'El servidor se quedó sin memoria RAM y cerró un programa. Si se repite, agregue memoria swap o suba de plan.'],
        ['oom', 'El servidor se quedó sin memoria RAM y cerró un programa. Si se repite, agregue memoria swap o suba de plan.'],
        ['killed process', 'El servidor cerró un programa por falta de memoria RAM.'],
        ['no space left', 'El disco está lleno. Revise el espacio en Monitoreo del VPS y borre lo que no necesite.'],
        ['max_children', 'Hubo más visitas al mismo tiempo de las que PHP puede atender. Si se repite, suba pm.max_children en la configuración de PHP-FPM.'],
        ['client intended to send too large body', 'Alguien intentó subir un archivo más grande de lo permitido. El límite es client_max_body_size en Nginx.'],
        ['upstream timed out', 'Una página tardó demasiado en responder.'],
        ['connect() to unix', 'Nginx no pudo comunicarse con PHP. Revise que PHP-FPM esté encendido.'],
        ['directory index of', 'Alguien intentó ver la lista de archivos de una carpeta; el servidor lo impidió.'],
        ['access forbidden by rule', 'Alguien pidió un archivo protegido (por ejemplo .env) y el servidor lo impidió. Está funcionando bien.'],
        ['ssl_do_handshake', 'Un visitante o robot no completó la conexión segura. Normalmente no requiere hacer nada.'],
        ['too many connections', 'La base de datos recibió más conexiones de las permitidas.'],
        ['access denied for user', 'Se intentó entrar a la base de datos con usuario o contraseña incorrectos.'],
        ['failed with result', 'Un servicio se cayó. Systemd normalmente lo vuelve a encender solo; revise su estado en Monitoreo del VPS.'],
        ['failed to start', 'Un servicio no pudo encender.'],
        ['certbot', 'Mensaje del certificado de seguridad (https). Si falla la renovación, la página mostrará «no segura».'],
        ['ip bloqueada automáticamente', 'fail2ban bloqueó una dirección que probaba contraseñas. Está protegiendo su servidor.'],
        ['bloqueada por el cortafuegos', 'El cortafuegos detuvo una conexión no permitida. Está funcionando bien.'],
        ['not in sudoers', 'Un usuario sin permiso intentó ejecutar un comando de administrador.'],
    ];

    private function ruta(): string
    {
        return (string) config('monitoreo.registro_vps');
    }

    /** @return array{instalado: bool, atrasado: bool, generado: ?int, situacion: array, eventos: array} */
    public function leer(): array
    {
        $vacio = ['instalado' => false, 'atrasado' => false, 'generado' => null, 'situacion' => [], 'eventos' => []];
        $ruta = $this->ruta();
        clearstatcache(true, $ruta);
        if (!@is_file($ruta) || @filesize($ruta) > self::MAX_BYTES) {
            return $vacio;
        }
        $d = json_decode((string) @file_get_contents($ruta), true);
        if (!is_array($d) || ($d['version'] ?? 0) !== 1) {
            return $vacio;
        }
        $visto = $this->visto();
        $eventos = [];
        foreach (array_slice(is_array($d['eventos'] ?? null) ? $d['eventos'] : [], 0, 2000) as $e) {
            if (!is_array($e) || !is_string($e['mensaje'] ?? null)) {
                continue;
            }
            $nivel = isset(self::NIVELES[$e['nivel'] ?? '']) ? $e['nivel'] : 'aviso';
            $eventos[] = [
                'id' => preg_replace('/[^a-f0-9]/', '', (string) ($e['id'] ?? '')),
                'categoria' => isset(self::CATEGORIAS[$e['categoria'] ?? '']) ? $e['categoria'] : 'servidor',
                'nivel' => $nivel, 'servicio' => mb_substr((string) ($e['servicio'] ?? ''), 0, 60), 'mensaje' => $e['mensaje'],
                'veces' => max(1, (int) ($e['veces'] ?? 1)), 'primera' => (int) ($e['primera'] ?? 0), 'ultima' => (int) ($e['ultima'] ?? 0),
                'dias' => is_array($e['dias'] ?? null) ? $e['dias'] : [],
                'pista' => self::pista($e['mensaje']),
                'nuevo' => $nivel !== 'info' && (int) ($e['ultima'] ?? 0) > $visto,
            ];
        }
        $generado = (int) ($d['generado'] ?? 0);

        return ['instalado' => true, 'atrasado' => $generado < time() - 900, 'generado' => $generado, 'situacion' => is_array($d['situacion'] ?? null) ? $d['situacion'] : [], 'eventos' => $eventos];
    }

    public static function pista(string $mensaje): ?string
    {
        $m = mb_strtolower($mensaje);
        foreach (self::PISTAS as [$clave, $texto]) {
            if (str_contains($m, $clave)) {
                return $texto;
            }
        }

        return null;
    }

    public function visto(): int
    {
        return (int) Storage::disk('local')->get(self::VISTO);
    }

    public function marcarVisto(): void
    {
        Storage::disk('local')->put(self::VISTO, (string) time());
    }

    /** Errores graves sin ver, para el numerito del menú (se lee el archivo como mucho una vez por minuto). */
    public function pendientes(): int
    {
        try {
            return (int) cache()->remember('vps:pendientes', 60, fn () => count(array_filter($this->leer()['eventos'], fn ($e) => $e['nuevo'] && in_array($e['nivel'], ['critico', 'error'], true))));
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Cosas por mejorar en el servidor: [título, explicación, comando o null]. */
    public function consejos(array $s, array $eventos): array
    {
        $c = [];
        if (!empty($s['servicios_caidos'])) {
            $c[] = ['Hay servicios caídos', implode(', ', array_map('strval', $s['servicios_caidos'])), 'systemctl --failed'];
        }
        if (!empty($s['reinicio_pendiente'])) {
            $c[] = ['El servidor pide reiniciarse', 'Hay actualizaciones que se terminan de aplicar al reiniciar. Hágalo en un momento de poco uso: tarda uno o dos minutos y los servicios de Mi CV vuelven solos.', 'sudo reboot'];
        }
        if (($s['actualizaciones']['seguridad'] ?? 0) > 0) {
            $c[] = ['Actualizaciones de seguridad pendientes: '.(int) $s['actualizaciones']['seguridad'], 'Conviene instalarlas pronto.', 'sudo apt update && sudo apt upgrade'];
        }
        $intentos = array_sum(array_map(fn ($e) => $e['servicio'] === 'ssh' && $e['categoria'] === 'seguridad' ? $e['veces'] : 0, $eventos));
        if (($s['fail2ban'] ?? null) === false) {
            $c[] = ['Falta el bloqueo automático de intrusos (fail2ban)', ($intentos ? number_format($intentos).' intentos fallidos de entrar en los últimos días. ' : '').'fail2ban bloquea solo a quien prueba contraseñas.', 'sudo apt install -y fail2ban && sudo systemctl enable --now fail2ban'];
        }
        if (!empty($s['ssh']['contrasena']) && ($s['ssh']['root'] ?? '') === 'yes') {
            $c[] = ['Se puede entrar como root solo con contraseña', 'Es lo que prueban los robots todo el día. Lo más seguro es entrar con una llave SSH; mientras tanto use una contraseña larga y única. No desactive la contraseña sin haber probado antes la llave, para no quedarse afuera.', null];
        }
        if (($s['cortafuegos'] ?? null) === false) {
            $c[] = ['El cortafuegos (ufw) no está activo', 'Si su proveedor ya tiene un cortafuegos propio, puede dejarlo así. Para activarlo, permita primero SSH y la web.', 'sudo ufw allow OpenSSH && sudo ufw allow "Nginx Full" && sudo ufw enable'];
        }

        return $c;
    }
}
