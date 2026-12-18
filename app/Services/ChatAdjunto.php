<?php

namespace App\Services;

use App\Jobs\ConvertirVideoChat;
use App\Models\JzSubida;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

/**
 * Adjuntos del chat (fotos, videos, notas de voz, audio y documentos).
 * Llegan por partes (JzSubida), se revisan (tipo real, antivirus, Office sin macros, PDF sin scripts),
 * a las fotos se les quitan los metadatos y todo se guarda cifrado (ChatCifrado).
 */
class ChatAdjunto
{
    public const TROZO = 8 * 1024 * 1024;

    /** extensión => [tipo, mimes aceptados, máximo en MB] */
    private const TIPOS = [
        'jpg' => ['foto', ['image/jpeg'], 30], 'jpeg' => ['foto', ['image/jpeg'], 30], 'png' => ['foto', ['image/png'], 30], 'webp' => ['foto', ['image/webp'], 30],
        'mp4' => ['video', ['video/mp4', 'application/mp4'], 1024], 'm4v' => ['video', ['video/mp4', 'video/x-m4v'], 1024], 'mov' => ['video', ['video/quicktime', 'video/mp4'], 1024],
        'webm' => ['multimedia', ['video/webm', 'audio/webm'], 1024], '3gp' => ['video', ['video/3gpp', 'audio/3gpp'], 1024],
        'ogg' => ['audio', ['audio/ogg', 'application/ogg', 'video/ogg'], 100], 'm4a' => ['audio', ['audio/mp4', 'video/mp4', 'audio/x-m4a'], 100],
        'mp3' => ['audio', ['audio/mpeg'], 100], 'wav' => ['audio', ['audio/wav', 'audio/x-wav'], 100], 'opus' => ['audio', ['audio/ogg', 'audio/opus'], 100],
        'pdf' => ['documento', ['application/pdf'], 100],
        'docx' => ['documento', ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'], 100],
        'xlsx' => ['documento', ['application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], 100],
        'pptx' => ['documento', ['application/zip', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'], 100],
        'txt' => ['documento', ['text/plain'], 20], 'csv' => ['documento', ['text/plain', 'text/csv'], 20],
    ];

    public static function raiz(): string
    {
        return \Illuminate\Support\Facades\Storage::disk('local')->path('chat');
    }

    /** Ruta absoluta de un archivo del disco privado (chat/c/…). */
    public static function ruta(string $relativa): string
    {
        return \Illuminate\Support\Facades\Storage::disk('local')->path($relativa);
    }

    public static function maximoBytes(string $nombre): ?int
    {
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));

        return isset(self::TIPOS[$ext]) ? self::TIPOS[$ext][2] * 1024 * 1024 : null;
    }

    /** Tamaño de cada parte: 8 MB o menos si PHP acepta menos por petición. */
    public static function trozo(): int
    {
        return \App\Services\Driver\Almacen::trozo();
    }

    /** Un archivo que llegó en una sola petición (archivos pequeños) se trata como una subida terminada. */
    public static function subidaDe(\Illuminate\Http\UploadedFile $f, int $userId, int $chatId): JzSubida
    {
        $s = JzSubida::create(['user_id' => $userId, 'chat_id' => $chatId, 'nombre' => mb_substr($f->getClientOriginalName(), 0, 200), 'tamano' => (int) $f->getSize(), 'recibido' => (int) $f->getSize(), 'trozos' => 1]);
        File::ensureDirectoryExists(self::raiz().'/subidas', 0700);
        File::copy($f->getRealPath(), self::parte($s));

        return $s;
    }

    public static function descartar(JzSubida $s): void
    {
        File::delete(self::parte($s));
        $s->delete();
    }

    public static function parte(JzSubida $s): string
    {
        return self::raiz().'/subidas/'.$s->id.'.part';
    }

    private static function fallar(string $m): never
    {
        throw ValidationException::withMessages(['archivo' => $m]);
    }

    /**
     * Revisa y guarda cifrada una subida terminada. $voz = nota de voz grabada en el chat.
     *
     * @return array campos para JzMensaje (archivo, miniatura, nombre, mime, bytes, tipo, meta, llave)
     */
    public static function guardar(JzSubida $s, bool $voz = false, array $ondas = []): array
    {
        @set_time_limit(900);
        $ruta = self::parte($s);
        clearstatcache(true, $ruta);
        if (!is_file($ruta) || filesize($ruta) !== (int) $s->tamano || $s->tamano === 0) {
            self::fallar('El archivo llegó incompleto. Vuelva a enviarlo.');
        }
        $nombre = mb_substr(preg_replace('/[\x00-\x1f\x7f\/\\\\]/u', '_', basename($s->nombre)), 0, 180);
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        if (!isset(self::TIPOS[$ext])) {
            self::fallar('Ese tipo de archivo no se puede enviar. Use fotos, videos, audio, PDF, Office o texto. No se aceptan ejecutables, macros ni código.');
        }
        [$tipo, $mimes, $maxMb] = self::TIPOS[$ext];
        if ($s->tamano > $maxMb * 1024 * 1024) {
            self::fallar('El máximo para este tipo de archivo es '.($maxMb >= 1024 ? ($maxMb / 1024).' GB' : $maxMb.' MB').'.');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($ruta);
        if (!in_array($mime, $mimes, true)) {
            self::fallar('El contenido del archivo no corresponde a su extensión.');
        }
        $tmp = self::raiz().'/tmp/'.Str::uuid();
        File::ensureDirectoryExists($tmp, 0700);
        try {
            $meta = [];
            if ($tipo === 'documento') {
                self::revisarDocumento($ruta, $ext);
            }
            self::antivirus($ruta, (int) $s->tamano);
            $original = $ruta;
            $mini = null;
            if ($tipo === 'foto') {
                // Foto limpia: sin GPS ni datos de la cámara, enderezada.
                $limpia = $tmp.'/foto.'.$ext;
                $fmt = $ext === 'png' ? 'png' : ($ext === 'webp' ? 'webp' : 'jpeg');
                Nodo::correr(resource_path('images/chat-limpiar.cjs'), [$ruta, $limpia, $fmt], 90);
                $original = $limpia;
                $mime = $fmt === 'jpeg' ? 'image/jpeg' : 'image/'.$fmt;
                $info = @getimagesize($limpia);
                if (!$info || $info[0] * $info[1] > 80000000) {
                    self::fallar('La foto no se puede abrir o supera 80 megapíxeles.');
                }
                $meta += ['ancho' => $info[0], 'alto' => $info[1]];
                $mini = $tmp.'/mini.jpg';
                Nodo::correr(resource_path('images/chat-miniatura.cjs'), [$limpia, $mini], 60);
            } elseif (in_array($tipo, ['video', 'audio', 'multimedia'], true)) {
                $p = self::probar($ruta);
                $v = collect($p['streams'])->first(fn ($x) => ($x['codec_type'] ?? '') === 'video' && empty($x['disposition']['attached_pic']));
                $a = collect($p['streams'])->firstWhere('codec_type', 'audio');
                $dur = (float) ($p['format']['duration'] ?? 0);
                if ($tipo === 'multimedia') {
                    $tipo = $v ? 'video' : 'audio';
                }
                if ($tipo === 'video' && !$v) {
                    $tipo = 'audio';
                }
                if ($tipo === 'audio' && !$a) {
                    self::fallar('El archivo no tiene una pista de audio válida.');
                }
                if ($tipo === 'audio' && $dur > 3 * 3600) {
                    self::fallar('El audio supera 3 horas.');
                }
                $meta['duracion'] = round($dur, 2);
                if ($tipo === 'video') {
                    $ancho = (int) ($v['width'] ?? 0);
                    $alto = (int) ($v['height'] ?? 0);
                    $giro = (int) ($v['side_data_list'][0]['rotation'] ?? $v['tags']['rotate'] ?? 0);
                    if (abs($giro) % 180 === 90) {
                        [$ancho, $alto] = [$alto, $ancho];
                    }
                    $meta += ['ancho' => $ancho, 'alto' => $alto];
                    $mini = $tmp.'/mini.jpg';
                    self::ffmpeg(['-ss', (string) round(min($dur * 0.1, 3), 2), '-i', $ruta, '-frames:v', '1', '-vf', 'scale=640:-2', '-q:v', '4', $mini], 120);
                    $pix = $v['pix_fmt'] ?? '';
                    $listo = in_array($v['codec_name'] ?? '', ['h264', 'vp8', 'vp9', 'av1'], true)
                        && !(($v['codec_name'] ?? '') === 'h264' && !in_array($pix, ['yuv420p', 'yuvj420p'], true))
                        && (!$a || in_array($a['codec_name'] ?? '', ['aac', 'mp3', 'opus', 'vorbis'], true))
                        && in_array($ext, ['mp4', 'm4v', 'mov', 'webm'], true);
                    $mime = $ext === 'webm' ? 'video/webm' : 'video/mp4';
                    if (!$listo) {
                        $meta['procesando'] = true; // se convierte a MP4 H.264 en segundo plano
                    }
                    if ($dur >= VideoHls::DESDE) {
                        $meta['hls_pendiente'] = true; // video largo: también se parte en pedacitos (HLS)
                    }
                } else {
                    $mime = ['ogg' => 'audio/ogg', 'opus' => 'audio/ogg', 'm4a' => 'audio/mp4', 'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'webm' => 'audio/webm', 'mp4' => 'audio/mp4', '3gp' => 'audio/mp4'][$ext] ?? 'audio/mpeg';
                    if ($voz) {
                        // Nota de voz: siempre Ogg/Opus como WhatsApp (corrige la duración que MediaRecorder no escribe y unifica Safari/Chrome).
                        $ogg = $tmp.'/voz.ogg';
                        self::ffmpeg(['-i', $ruta, '-vn', '-map_metadata', '-1', '-ac', '1', '-c:a', 'libopus', '-b:a', '32k', '-application', 'voip', $ogg], 300);
                        $dur = (float) (self::probar($ogg)['format']['duration'] ?? $dur);
                        $meta['duracion'] = round($dur, 2);
                        $original = $ogg;
                        $mime = 'audio/ogg';
                        $nombre = 'Nota de voz.ogg';
                        $tipo = 'voz';
                        $meta['ondas'] = array_values(array_map(fn ($x) => max(0, min(100, (int) $x)), array_slice($ondas, 0, 64)));
                    }
                }
            }
            File::ensureDirectoryExists(self::raiz().'/c', 0700);
            $archivo = 'chat/c/'.Str::uuid();
            $llave = ChatCifrado::cifrar($original, self::ruta($archivo));
            $campos = [
                'archivo' => $archivo, 'llave' => $llave, 'nombre' => $nombre, 'mime' => $mime,
                'bytes' => filesize($original), 'tipo' => $tipo,
            ];
            if ($mini && is_file($mini)) {
                $campos['miniatura'] = 'chat/c/'.Str::uuid();
                $meta['llave_mini'] = ChatCifrado::cifrar($mini, self::ruta($campos['miniatura']));
            }
            $campos['meta'] = $meta;

            return $campos;
        } finally {
            File::deleteDirectory($tmp);
        }
    }

    public static function probar(string $ruta): array
    {
        $p = new Process([(string) config('driver.ffprobe'), '-v', 'error', '-print_format', 'json', '-show_format', '-show_streams', $ruta], null, null, null, 120);
        $p->run();
        $j = json_decode($p->getOutput(), true);
        if (!is_array($j) || empty($j['streams'])) {
            self::fallar('No se pudo leer el video o audio. Puede estar dañado.');
        }

        return $j;
    }

    public static function ffmpeg(array $args, int $tiempo): void
    {
        $p = new Process(array_merge([(string) config('driver.ffmpeg'), '-hide_banner', '-loglevel', 'error', '-y'], $args), null, null, null, $tiempo);
        $p->run();
        if (!$p->isSuccessful()) {
            throw new \RuntimeException('ffmpeg: '.Str::limit(trim($p->getErrorOutput()), 200));
        }
    }

    /** Antivirus obligatorio: si falla o no está, el archivo se rechaza (fallo cerrado). */
    private static function antivirus(string $ruta, int $bytes): void
    {
        try {
            $p = new Process([config('chat.antivirus'), '--no-summary', '--infected', $ruta], null, null, null, max(60, (int) ceil($bytes / (5 * 1024 * 1024))));
            $p->run();
            if (!$p->isSuccessful()) {
                self::fallar('Archivo rechazado por el antivirus o antivirus no disponible. Consulte al administrador.');
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            self::fallar('El antivirus no está disponible. Intente más tarde.');
        }
    }

    /** Office sin macros, objetos ni vínculos externos; PDF sin scripts ni archivos incrustados. */
    private static function revisarDocumento(string $ruta, string $ext): void
    {
        if ($ext === 'pdf') {
            $h = fopen($ruta, 'rb');
            $prev = '';
            while (!feof($h)) {
                $b = $prev.fread($h, 1024 * 1024);
                if (preg_match('~/((JavaScript|JS|Launch|EmbeddedFile|RichMedia|OpenAction|AA)\b)~i', $b)) {
                    fclose($h);
                    self::fallar('No se aceptan PDF con acciones, scripts o archivos incrustados.');
                }
                $prev = substr($b, -32);
            }
            fclose($h);

            return;
        }
        if (in_array($ext, ['txt', 'csv'], true)) {
            return;
        }
        $z = new \ZipArchive();
        if ($z->open($ruta) !== true || $z->locateName('[Content_Types].xml') === false) {
            self::fallar('Documento de Office no válido.');
        }
        try {
            $prefijo = ['docx' => 'word/', 'xlsx' => 'xl/', 'pptx' => 'ppt/'][$ext];
            $total = 0;
            $raiz = false;
            if ($z->numFiles > 3000) {
                self::fallar('Documento demasiado complejo.');
            }
            for ($i = 0; $i < $z->numFiles; $i++) {
                $st = $z->statIndex($i);
                $n = $st['name'];
                $total += $st['size'];
                $raiz = $raiz || str_starts_with($n, $prefijo);
                if ($total > 300 * 1024 * 1024 || preg_match('~(vbaProject|activeX|embeddings/|\.\./|\.(exe|dll|js|ps1|bat|com|vbs|html|htm)$)~i', $n)) {
                    self::fallar('El documento contiene macros o contenido incrustado no permitido.');
                }
                if (str_ends_with($n, '.rels') && preg_match('/TargetMode\s*=\s*[\'"]External/i', (string) $z->getFromIndex($i))) {
                    self::fallar('Quite los vínculos externos del documento antes de enviarlo.');
                }
            }
            if (!$raiz) {
                self::fallar('El contenido no corresponde a la extensión.');
            }
        } finally {
            $z->close();
        }
    }

    /** Copia un adjunto cifrado (reenviar): mismo contenido, mismo cifrado, archivo propio. */
    public static function copiar(?string $archivo): ?string
    {
        if (!$archivo || !is_file($origen = self::ruta($archivo))) {
            return null;
        }
        $nuevo = 'chat/c/'.Str::uuid();
        File::ensureDirectoryExists(self::raiz().'/c', 0700);
        File::copy($origen, self::ruta($nuevo));

        return $nuevo;
    }

    public static function borrar(?string ...$archivos): void
    {
        foreach (array_filter($archivos) as $a) {
            File::delete(self::ruta($a));
        }
    }

    public static function despacharConversion(int $mensajeId): void
    {
        ConvertirVideoChat::dispatch($mensajeId);
    }

    /** Todos los archivos en disco de un mensaje (original, miniatura y video por pedacitos). */
    public static function archivosDe(?string $archivo, ?string $miniatura, ?array $meta): array
    {
        return array_values(array_filter([$archivo, $miniatura, $meta['hls']['archivo'] ?? null]));
    }

    /**
     * Parte un video del chat en pedacitos (HLS) en varias calidades. Todos los pedacitos se guardan juntos en un solo
     * archivo cifrado; la lista dice dónde empieza y cuánto mide cada uno, así cada pedido descifra solo su parte.
     *
     * @return array{archivo: string, llave: string, var: array} para meta['hls']
     */
    public static function partirVideo(string $fuente, string $tmp, int $tiempo): array
    {
        $dir = $tmp.'/hls';
        $vars = VideoHls::generar($fuente, $dir, self::probar($fuente), $tiempo);
        $pack = $tmp.'/hls.pack';
        $out = fopen($pack, 'wb');
        $pos = 0;
        try {
            foreach ($vars as $k => $v) {
                $lista = [];
                foreach ($v['seg'] as [$dur, $nombre]) {
                    $in = fopen($dir.'/v'.$k.'/'.$nombre, 'rb');
                    $n = stream_copy_to_stream($in, $out);
                    fclose($in);
                    $lista[] = [$dur, $pos, $n];
                    $pos += $n;
                }
                $vars[$k]['seg'] = $lista;
            }
        } finally {
            fclose($out);
        }
        File::ensureDirectoryExists(self::raiz().'/c', 0700);
        $archivo = 'chat/c/'.Str::uuid();
        $llave = ChatCifrado::cifrar($pack, self::ruta($archivo));

        return ['archivo' => $archivo, 'llave' => \Illuminate\Support\Facades\Crypt::encryptString($llave), 'var' => $vars];
    }
}
