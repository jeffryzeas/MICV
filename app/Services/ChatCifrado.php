<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Adjuntos del chat cifrados en reposo con AES-256-CTR.
 *
 * - Cada archivo tiene su propia llave aleatoria de 256 bits y su propio IV; la llave se guarda
 *   en la base de datos cifrada con APP_KEY (columna jz_mensajes.llave, cast «encrypted»).
 * - CTR permite descifrar desde cualquier byte: el video y el audio se pueden adelantar (Range)
 *   sin descifrar el archivo completo.
 * - Se guarda un HMAC-SHA256 del archivo cifrado para detectar si fue alterado.
 * - En el disco solo queda texto cifrado sin extensión: aunque alguien copie la carpeta, no puede abrirlo.
 */
class ChatCifrado
{
    private const BLOQUE = 1024 * 1024; // múltiplo de 16

    /** Máximo por respuesta parcial de video o audio. */
    public const PARTE_MEDIO = 8 * 1024 * 1024;

    /** Cifra $origen en $destino (rutas absolutas). Devuelve la llave serializada para guardar en la BD. */
    public static function cifrar(string $origen, string $destino): string
    {
        $llave = random_bytes(32);
        $iv = random_bytes(16);
        $mac = hash_init('sha256', HASH_HMAC, self::llaveMac($llave));
        $in = fopen($origen, 'rb');
        $out = fopen($destino, 'wb');
        if (!$in || !$out) {
            throw new RuntimeException('No se pudo cifrar el archivo.');
        }
        try {
            $n = 0;
            while (!feof($in)) {
                $plano = fread($in, self::BLOQUE);
                if ($plano === '' || $plano === false) {
                    break;
                }
                $cifrado = openssl_encrypt($plano, 'aes-256-ctr', $llave, OPENSSL_RAW_DATA, self::contador($iv, $n));
                if ($cifrado === false) {
                    throw new RuntimeException('No se pudo cifrar el archivo.');
                }
                hash_update($mac, $cifrado);
                fwrite($out, $cifrado);
                $n += intdiv(self::BLOQUE, 16);
            }
        } finally {
            fclose($in);
            fclose($out);
        }
        @chmod($destino, 0600);

        return json_encode(['v' => 1, 'k' => base64_encode($llave), 'iv' => base64_encode($iv), 'mac' => hash_final($mac)]);
    }

    /** Datos de la llave. */
    private static function partes(string $llave): array
    {
        $d = json_decode($llave, true);
        if (!is_array($d) || ($d['v'] ?? 0) !== 1) {
            throw new RuntimeException('Llave de archivo no válida.');
        }

        return [base64_decode($d['k']), base64_decode($d['iv']), $d['mac']];
    }

    private static function llaveMac(string $llave): string
    {
        return hash_hmac('sha256', 'micv-chat-mac', $llave, true);
    }

    /** IV + n (suma de 128 bits, big-endian): el contador del bloque n de 16 bytes. */
    public static function contador(string $iv, int $n): string
    {
        $bytes = array_values(unpack('C*', $iv));
        for ($i = 15; $i >= 0 && $n > 0; $i--) {
            $suma = $bytes[$i] + ($n & 0xFF);
            $bytes[$i] = $suma & 0xFF;
            $n = ($n >> 8) + ($suma >> 8);
        }

        return pack('C*', ...$bytes);
    }

    /** Comprueba que el archivo cifrado no fue alterado. */
    public static function integro(string $ruta, string $llave): bool
    {
        [$k, , $mac] = self::partes($llave);
        $h = hash_init('sha256', HASH_HMAC, self::llaveMac($k));
        hash_update_file($h, $ruta);

        return hash_equals($mac, hash_final($h));
    }

    /** Descifra los bytes [$inicio, $fin] y los va entregando a $salida. */
    public static function descifrarRango(string $ruta, string $llave, int $inicio, int $fin, callable $salida): void
    {
        [$k, $iv] = self::partes($llave);
        $f = fopen($ruta, 'rb');
        if (!$f) {
            throw new RuntimeException('No se pudo leer el archivo.');
        }
        try {
            $pos = $inicio - ($inicio % 16); // CTR: se empieza en el bloque de 16 bytes que contiene $inicio
            fseek($f, $pos);
            while ($pos <= $fin) {
                $falta = $fin - $pos + 1;
                $pedir = min(self::BLOQUE, $falta + ((16 - $falta % 16) % 16)); // siempre múltiplo de 16
                $cifrado = fread($f, $pedir);
                if ($cifrado === '' || $cifrado === false) {
                    break;
                }
                $plano = openssl_decrypt($cifrado, 'aes-256-ctr', $k, OPENSSL_RAW_DATA, self::contador($iv, intdiv($pos, 16)));
                $desde = max(0, $inicio - $pos);
                $hasta = min(strlen($plano), $fin - $pos + 1);
                if ($hasta > $desde) {
                    $salida(substr($plano, $desde, $hasta - $desde));
                }
                $pos += strlen($cifrado);
                if (strlen($cifrado) < $pedir) {
                    break; // fin del archivo
                }
            }
        } finally {
            fclose($f);
        }
    }

    /** Descifra el archivo completo a una ruta (para procesarlo, por ejemplo convertir un video). */
    public static function descifrarA(string $ruta, string $llave, string $destino): void
    {
        $out = fopen($destino, 'wb');
        clearstatcache(true, $ruta);
        try {
            if (filesize($ruta) > 0) {
                self::descifrarRango($ruta, $llave, 0, filesize($ruta) - 1, fn ($d) => fwrite($out, $d));
            }
        } finally {
            fclose($out);
        }
    }

    /**
     * Respuesta HTTP que descifra al vuelo, con soporte de Range (206) para adelantar video y audio.
     * $disposicion: inline | attachment.
     */
    public static function respuesta(Request $r, string $ruta, string $llave, string $mime, string $nombre, string $disposicion = 'inline'): StreamedResponse
    {
        clearstatcache(true, $ruta);
        $tamano = filesize($ruta);
        $inicio = 0;
        $fin = $tamano - 1;
        $estado = 200;
        if ($tamano > 0 && preg_match('/^bytes=(\d*)-(\d*)$/', (string) $r->header('Range'), $m)) {
            if ($m[1] === '' && $m[2] !== '') { // últimos N bytes
                $inicio = max(0, $tamano - (int) $m[2]);
            } else {
                $inicio = (int) $m[1];
                $fin = $m[2] !== '' ? min((int) $m[2], $tamano - 1) : $tamano - 1;
            }
            if ($inicio > $fin || $inicio >= $tamano) {
                return new StreamedResponse(fn () => null, 416, ['Content-Range' => 'bytes */'.$tamano]);
            }
            // Los reproductores piden «desde aquí hasta el final»: se entrega por partes de 8 MB
            // (el navegador pide la siguiente sola). Así un video largo no queda en un pedido eterno que el servidor corta.
            if (str_starts_with($mime, 'video/') || str_starts_with($mime, 'audio/')) {
                $fin = min($fin, $inicio + self::PARTE_MEDIO - 1);
            }
            $estado = 206;
        } elseif ($tamano <= 50 * 1024 * 1024 && !self::integro($ruta, $llave)) {
            // Descarga completa de un archivo mediano: se verifica antes de entregarlo.
            abort(409, 'El archivo está dañado o fue alterado.');
        }
        $ascii = Str::ascii($nombre) ?: 'archivo';
        $cabeceras = [
            'Content-Type' => $mime,
            'Content-Length' => (string) ($fin - $inicio + 1),
            'Accept-Ranges' => 'bytes',
            'Content-Disposition' => $disposicion.'; filename="'.addcslashes($ascii, '"\\').'"; filename*=UTF-8\'\''.rawurlencode($nombre),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'; media-src 'self'; img-src 'self'",
        ];
        if ($estado === 206) {
            $cabeceras['Content-Range'] = 'bytes '.$inicio.'-'.$fin.'/'.$tamano;
        }

        return new StreamedResponse(function () use ($ruta, $llave, $inicio, $fin) {
            if ($fin < $inicio) {
                return;
            }
            self::descifrarRango($ruta, $llave, $inicio, $fin, function ($datos) {
                echo $datos;
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            });
        }, $estado, $cabeceras);
    }
}
