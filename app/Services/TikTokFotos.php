<?php

namespace App\Services;

use App\Jobs\GuardarTikTokAvatar;
use App\Models\TikTokAdjunto;
use App\Models\TikTokComentario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Una sola foto de perfil por usuario de TikTok (y cuenta monitoreada).
 *
 * - La foto se identifica por el usuario, no por la dirección: TikTok firma las direcciones y las cambia
 *   a cada rato aunque la imagen sea la misma.
 * - "imagen_clave" es la huella de la imagen (la ruta sin firma ni tamaño). Solo si cambia se descarga de nuevo,
 *   y la nueva reemplaza a la anterior en la misma carpeta.
 * - Si el usuario quita su foto (TikTok muestra la genérica), se borra la guardada.
 */
class TikTokFotos
{
    public const SIN_FOTO = 'sin_foto';

    /** Reintento de una foto que falló, si el usuario vuelve a aparecer después de este tiempo. */
    public const REINTENTO_MS = 6 * 3600 * 1000;

    /** Huella estable de la imagen: la misma foto en cualquier servidor, tamaño o firma da la misma huella. */
    public static function imagenClave(string $url): ?string
    {
        $ruta = parse_url($url, PHP_URL_PATH);
        if (!is_string($ruta) || $ruta === '' || $ruta === '/') {
            return null;
        }
        $ruta = strtolower(rawurldecode($ruta));
        // TikTok usa una imagen genérica cuando la persona no tiene foto.
        if (str_contains($ruta, 'default') || str_contains($ruta, '1594805258216454')) {
            return self::SIN_FOTO;
        }
        // "/tos-alisg-avt-0068/1fe3...~tplv-tiktokx-cropcenter:100:100.webp" -> "/tos-alisg-avt-0068/1fe3..."
        $ruta = preg_replace('/~.*$/', '', $ruta);
        $ruta = preg_replace('/\.(jpe?g|png|webp|image|heic|avif)$/', '', $ruta);

        return hash('sha256', $ruta);
    }

    /**
     * Devuelve la foto (id del adjunto) que corresponde al usuario y si hay que descargarla.
     *
     * @return array{0: ?string, 1: bool}
     */
    public function asignar(int $cuentaId, ?int $liveId, string $usuarioClave, string $url, int $ms): array
    {
        $imagen = self::imagenClave($url);
        if ($imagen === null) {
            return [null, false];
        }
        $adj = TikTokAdjunto::where('cuenta_id', $cuentaId)->where('usuario_clave', $usuarioClave)->first();

        if ($imagen === self::SIN_FOTO) {
            if ($adj && $adj->imagen_clave !== self::SIN_FOTO) {
                $this->quitarFoto($adj, $url, $ms);
            }

            return [null, false];
        }

        if (!$adj) {
            try {
                $adj = TikTokAdjunto::create([
                    'id' => (string) Str::uuid(), 'cuenta_id' => $cuentaId, 'live_id' => $liveId, 'usuario_clave' => $usuarioClave,
                    'origen_url' => $url, 'url_sha256' => hash('sha256', $url), 'imagen_clave' => $imagen,
                    'observado_ms' => $ms, 'estado' => 'pendiente',
                ]);

                return [$adj->id, true];
            } catch (QueryException) {
                // Otro proceso la creó al mismo tiempo: se usa esa.
                $adj = TikTokAdjunto::where('cuenta_id', $cuentaId)->where('usuario_clave', $usuarioClave)->first();
                if (!$adj) {
                    return [null, false];
                }
            }
        }

        $cambio = $adj->imagen_clave !== $imagen;
        $reintentar = !$cambio && $adj->error !== null && ($adj->revisado_ms ?? 0) < $ms - self::REINTENTO_MS;
        if ($cambio || $reintentar) {
            $datos = ['origen_url' => $url, 'url_sha256' => hash('sha256', $url), 'imagen_clave' => $imagen, 'observado_ms' => $ms, 'live_id' => $liveId ?? $adj->live_id];
            // Con foto guardada: se sigue mostrando la anterior mientras llega la nueva.
            $datos += $adj->archivo ? ['actualizar' => true] : ['estado' => 'pendiente'];
            $adj->update($datos);

            return [$adj->id, true];
        }

        return [$adj->id, false];
    }

    public function encolar(string $id): void
    {
        try {
            GuardarTikTokAvatar::dispatch($id);
        } catch (\Throwable) {
            \Illuminate\Support\Facades\Log::warning('TikTok: cola de fotos no disponible.', ['adjunto' => $id]);
        }
    }

    private function quitarFoto(TikTokAdjunto $adj, string $url, int $ms): void
    {
        Storage::disk('local')->deleteDirectory('tiktok/avatares/' . $adj->id);
        $adj->update([
            'estado' => self::SIN_FOTO, 'actualizar' => false, 'archivo' => null, 'miniatura' => null, 'sha256' => null, 'mime' => null, 'bytes' => null,
            'origen_url' => $url, 'url_sha256' => hash('sha256', $url), 'imagen_clave' => self::SIN_FOTO, 'observado_ms' => $ms, 'revisado_ms' => $ms, 'error' => null,
        ]);
    }

    /**
     * Limpia las fotos repetidas de antes: deja una por usuario (la más reciente descargada) y borra las demás.
     *
     * @return array{usuarios: int, conservadas: int, borradas: int, huerfanas: int, bytes_liberados: int}
     */
    public function unificar(bool $simular = false, ?callable $avance = null): array
    {
        $disk = Storage::disk('local');
        $r = ['usuarios' => 0, 'conservadas' => 0, 'borradas' => 0, 'huerfanas' => 0, 'bytes_liberados' => 0];

        // Usuario de cada foto antigua, según los comentarios que la usan.
        $duenos = TikTokComentario::query()->whereNotNull('avatar_id')->whereNotNull('autor_clave')
            ->selectRaw('avatar_id, MIN(autor_clave) AS autor_clave')->groupBy('avatar_id')
            ->pluck('autor_clave', 'avatar_id');

        $grupos = [];
        TikTokAdjunto::query()->orderBy('created_at')->each(function (TikTokAdjunto $a) use (&$grupos, $duenos) {
            $clave = $a->usuario_clave ?: ($duenos[$a->id] ?? null);
            $grupos[$clave ? $a->cuenta_id . ':' . $clave : 'huerfana:' . $a->id][] = $a;
        }, 500);

        foreach ($grupos as $clave => $fotos) {
            if (str_starts_with($clave, 'huerfana:')) {
                // Sin ningún comentario que la use: no se muestra en ninguna parte.
                foreach ($fotos as $a) {
                    $r['huerfanas']++;
                    $r['bytes_liberados'] += (int) $a->bytes;
                    if (!$simular) {
                        $disk->deleteDirectory('tiktok/avatares/' . $a->id);
                        $a->delete();
                    }
                }
                continue;
            }
            $r['usuarios']++;
            usort($fotos, fn ($x, $y) => [$y->estado === 'listo', $y->descargado_ms ?? 0, $y->observado_ms] <=> [$x->estado === 'listo', $x->descargado_ms ?? 0, $x->observado_ms]);
            $queda = array_shift($fotos);
            $r['conservadas']++;
            $usuario = substr($clave, strpos($clave, ':') + 1);
            if (!$simular) {
                DB::transaction(function () use ($queda, $fotos, $usuario, $disk) {
                    $ids = array_map(fn ($a) => $a->id, $fotos);
                    if ($ids) {
                        TikTokComentario::whereIn('avatar_id', $ids)->update(['avatar_id' => $queda->id]);
                        TikTokAdjunto::whereIn('id', $ids)->delete();
                    }
                    $queda->update(['usuario_clave' => $usuario, 'imagen_clave' => $queda->imagen_clave ?: self::imagenClave((string) $queda->origen_url)]);
                    DB::afterCommit(function () use ($ids, $disk) {
                        foreach ($ids as $id) {
                            $disk->deleteDirectory('tiktok/avatares/' . $id);
                        }
                    });
                });
            }
            foreach ($fotos as $a) {
                $r['borradas']++;
                $r['bytes_liberados'] += (int) $a->bytes;
            }
            if ($avance) {
                $avance($r);
            }
        }

        return $r;
    }
}
