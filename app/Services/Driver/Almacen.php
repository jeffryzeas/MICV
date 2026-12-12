<?php

namespace App\Services\Driver;

use App\Jobs\ProcesarVistaDriver;
use App\Models\Driver\Evento;
use App\Models\Driver\Item;
use App\Models\Driver\Subida;
use App\Models\Driver\Version;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/** Operaciones del Driver: subir por partes, carpetas, mover, copiar, papelera, versiones y ZIP. */
class Almacen
{
    public const TROZO = 8 * 1024 * 1024; // 8 MB por parte: cabe en cualquier límite de PHP/Nginx
    public const RESERVA = 1024 * 1024 * 1024; // siempre dejar 1 GB libre en el disco
    public const DIAS_PAPELERA = 30;

    private const CLASES = [
        'imagen' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'tif', 'tiff', 'heic', 'heif', 'avif', 'svg', 'ico'],
        'video' => ['mp4', 'm4v', 'mov', 'webm', 'mkv', 'avi', 'wmv', 'flv', '3gp', 'mpg', 'mpeg', 'ts', 'mts', 'm2ts', 'ogv'],
        'audio' => ['mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus', 'flac', 'wma', 'amr', 'aiff', 'aif'],
        'pdf' => ['pdf'],
        'office' => ['doc', 'docx', 'odt', 'rtf', 'xls', 'xlsx', 'ods', 'csv', 'ppt', 'pptx', 'odp'],
        'texto' => ['txt', 'md', 'json', 'xml', 'log', 'ini', 'yml', 'yaml', 'html', 'htm', 'css', 'js', 'php', 'py', 'sql', 'sh', 'env', 'conf'],
        'comprimido' => ['zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'xz'],
    ];

    /** Tamaño de cada parte: 8 MB o menos si PHP acepta menos por petición (con margen). */
    public static function trozo(): int
    {
        $bytes = function (string $v): int {
            $v = trim($v);
            $n = (int) $v;
            return match (strtolower(substr($v, -1))) { 'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n };
        };
        $limites = array_filter([self::TROZO, $bytes((string) ini_get('upload_max_filesize')), $bytes((string) ini_get('post_max_size'))]);

        return max(256 * 1024, min($limites) - 128 * 1024);
    }

    public function raiz(): string
    {
        return storage_path('app/private/driver');
    }

    public function absoluta(string $ruta): string
    {
        return $this->raiz().'/'.ltrim($ruta, '/');
    }

    public function dirVistas(Item $i): string
    {
        return $this->raiz().'/vistas/'.$i->uuid;
    }

    public static function clase(?string $ext): string
    {
        $ext = strtolower((string) $ext);
        foreach (self::CLASES as $clase => $exts) {
            if (in_array($ext, $exts, true)) {
                return $clase;
            }
        }

        return 'otro';
    }

    public static function extension(string $nombre): ?string
    {
        $e = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));

        return $e !== '' && strlen($e) <= 20 && preg_match('/^[a-z0-9]+$/', $e) ? $e : null;
    }

    public static function limpiarNombre(string $nombre): string
    {
        $n = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', $nombre));
        $n = preg_replace('/\s+/u', ' ', $n);
        $n = trim($n, ' .');
        if ($n === '') {
            throw new RuntimeException('Escriba un nombre válido.');
        }

        return Str::limit($n, 200, '');
    }

    // ───────────── espacio ─────────────

    public function espacio(): array
    {
        $libre = @disk_free_space(storage_path()) ?: 0;
        $total = @disk_total_space(storage_path()) ?: 0;

        return ['usado' => (int) Version::sum('tamano'), 'libre' => (int) max(0, $libre - self::RESERVA), 'disco' => (int) $total];
    }

    private function asegurarEspacio(int $bytes): void
    {
        $libre = @disk_free_space(storage_path());
        if ($libre !== false && $libre - self::RESERVA < $bytes) {
            throw new RuntimeException('No hay espacio suficiente en el servidor para este archivo.');
        }
    }

    // ───────────── nombres ─────────────

    /** Devuelve un nombre libre en la carpeta: «foto.jpg» → «foto (2).jpg». */
    public function nombreLibre(?int $parentId, int $ownerId, string $nombre, ?int $excepto = null): string
    {
        $existe = fn (string $n) => Item::vivos()->where('owner_id', $ownerId)->where('parent_id', $parentId)
            ->when($excepto, fn ($q) => $q->where('id', '!=', $excepto))->whereRaw('LOWER(nombre) = ?', [mb_strtolower($n)])->exists();
        if (!$existe($nombre)) {
            return $nombre;
        }
        $ext = pathinfo($nombre, PATHINFO_EXTENSION);
        $base = $ext !== '' ? mb_substr($nombre, 0, -mb_strlen($ext) - 1) : $nombre;
        $base = preg_replace('/ \(\d+\)$/u', '', $base);
        for ($k = 2; $k < 10000; $k++) {
            $n = $base.' ('.$k.')'.($ext !== '' ? '.'.$ext : '');
            if (!$existe($n)) {
                return $n;
            }
        }

        return $base.' '.Str::random(4).($ext !== '' ? '.'.$ext : '');
    }

    public function buscarPorNombre(?int $parentId, int $ownerId, string $nombre): ?Item
    {
        return Item::vivos()->where('owner_id', $ownerId)->where('parent_id', $parentId)->where('tipo', 'archivo')
            ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->first();
    }

    // ───────────── carpetas ─────────────

    public function crearCarpeta(User $u, ?Item $padre, string $nombre, ?string $color = null): Item
    {
        $nombre = self::limpiarNombre($nombre);
        $owner = $padre?->owner_id ?? $u->id;
        $c = Item::create([
            'owner_id' => $owner, 'parent_id' => $padre?->id, 'tipo' => 'carpeta',
            'nombre' => $this->nombreLibre($padre?->id, $owner, $nombre), 'color' => $color,
            'creado_por' => $u->id, 'actualizado_por' => $u->id,
        ]);
        $this->evento($c, $u, 'crear', 'Carpeta creada');

        return $c;
    }

    /** Crea (o reutiliza) la ruta de carpetas «a/b/c» dentro de $padre. Para subir carpetas completas. */
    public function asegurarRuta(User $u, ?Item $padre, string $ruta): ?Item
    {
        foreach (array_filter(explode('/', str_replace('\\', '/', $ruta)), fn ($p) => trim($p) !== '' && $p !== '.' && $p !== '..') as $parte) {
            $parte = self::limpiarNombre($parte);
            $owner = $padre?->owner_id ?? $u->id;
            $existente = Item::vivos()->where('owner_id', $owner)->where('parent_id', $padre?->id)->where('tipo', 'carpeta')
                ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($parte)])->first();
            $padre = $existente ?? $this->crearCarpeta($u, $padre, $parte);
        }

        return $padre;
    }

    // ───────────── subidas por partes ─────────────

    public function iniciarSubida(User $u, ?Item $padre, string $nombre, int $tamano, ?Item $reemplaza = null): Subida
    {
        $nombre = self::limpiarNombre($nombre);
        if ($tamano < 0) {
            throw new RuntimeException('Tamaño no válido.');
        }
        $this->asegurarEspacio($tamano);
        File::ensureDirectoryExists($this->raiz().'/subidas', 0700);
        $s = Subida::create(['user_id' => $u->id, 'parent_id' => $padre?->id, 'item_id' => $reemplaza?->id, 'nombre' => $nombre, 'tamano' => $tamano]);
        touch($this->parte($s));

        return $s;
    }

    public function parte(Subida $s): string
    {
        return $this->raiz().'/subidas/'.$s->id.'.part';
    }

    /** Agrega una parte. Las partes llegan en orden; reenviar una ya recibida no hace nada. */
    public function recibirTrozo(Subida $s, int $indice, UploadedFile $trozo): Subida
    {
        if ($indice < $s->trozos) {
            return $s; // reintento de una parte que ya llegó
        }
        if ($indice !== $s->trozos) {
            throw new RuntimeException('Falta una parte anterior del archivo. Reintente la subida.');
        }
        $bytes = $trozo->getSize();
        if ($bytes > self::TROZO || $s->recibido + $bytes > $s->tamano) {
            throw new RuntimeException('La parte recibida no coincide con el tamaño del archivo.');
        }
        $in = fopen($trozo->getRealPath(), 'rb');
        $out = fopen($this->parte($s), 'ab');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        clearstatcache(true, $this->parte($s));
        $s->update(['recibido' => filesize($this->parte($s)), 'trozos' => $s->trozos + 1]);

        return $s;
    }

    public function cancelarSubida(Subida $s): void
    {
        File::delete($this->parte($s));
        $s->delete();
    }

    public function terminarSubida(Subida $s, User $u): Item
    {
        $ruta = $this->parte($s);
        clearstatcache(true, $ruta);
        if (!is_file($ruta) || filesize($ruta) !== (int) $s->tamano) {
            throw new RuntimeException('El archivo llegó incompleto. Vuelva a subirlo.');
        }
        $item = $s->item_id ? Item::find($s->item_id) : null;
        $padre = $s->parent_id ? Item::find($s->parent_id) : null;
        $version = $this->guardarArchivo($ruta, $s->nombre, $u);
        $s->delete();

        return $item ? $this->nuevaVersion($item, $version, $u) : $this->crearArchivo($u, $padre, $s->nombre, $version);
    }

    /** Mueve un archivo físico al almacén y devuelve los datos de la versión (sin guardar aún). */
    public function guardarArchivo(string $origen, string $nombre, ?User $u, bool $copiar = false): array
    {
        $destino = 'archivos/'.now()->format('Y/m').'/'.Str::uuid().'.bin';
        File::ensureDirectoryExists(dirname($this->absoluta($destino)), 0700);
        $copiar ? File::copy($origen, $this->absoluta($destino)) : File::move($origen, $this->absoluta($destino));
        $abs = $this->absoluta($destino);

        return [
            'ruta' => $destino, 'tamano' => filesize($abs), 'hash' => hash_file('sha256', $abs),
            'mime' => $this->mime($abs, $nombre), 'nombre' => $nombre, 'subido_por' => $u?->id,
        ];
    }

    public function mime(string $abs, string $nombre): string
    {
        $m = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($abs);
        $ext = self::extension($nombre);
        // finfo no reconoce bien algunos formatos de oficina y video: se completa por extensión.
        $porExt = ['docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'mov' => 'video/quicktime',
            'webm' => 'video/webm', 'mkv' => 'video/x-matroska', 'm4a' => 'audio/mp4', 'mp3' => 'audio/mpeg', 'csv' => 'text/csv', 'svg' => 'image/svg+xml'];
        if ($ext && isset($porExt[$ext]) && in_array($m, ['application/zip', 'application/octet-stream', 'text/plain', 'application/xml', 'text/xml', 'image/svg'], true)) {
            return $porExt[$ext];
        }

        return $m ?: 'application/octet-stream';
    }

    public function crearArchivo(User $u, ?Item $padre, string $nombre, array $version, bool $avisar = true): Item
    {
        return DB::transaction(function () use ($u, $padre, $nombre, $version, $avisar) {
            $owner = $padre?->owner_id ?? $u->id;
            $ext = self::extension($nombre);
            $item = Item::create([
                'owner_id' => $owner, 'parent_id' => $padre?->id, 'tipo' => 'archivo',
                'nombre' => $this->nombreLibre($padre?->id, $owner, self::limpiarNombre($nombre)),
                'ext' => $ext, 'clase' => self::clase($ext), 'mime' => $version['mime'], 'tamano' => $version['tamano'],
                'creado_por' => $u->id, 'actualizado_por' => $u->id, 'vista_estado' => 'pendiente',
            ]);
            $v = Version::create(['item_id' => $item->id, 'numero' => 1] + $version);
            $item->update(['version_id' => $v->id]);
            $this->evento($item, $u, 'subir', $this->peso($version['tamano']));
            if ($avisar) {
                ProcesarVistaDriver::dispatch($item->id)->onQueue('driver')->afterCommit();
            }

            return $item;
        });
    }

    public function nuevaVersion(Item $item, array $version, User $u, ?string $nota = null): Item
    {
        return DB::transaction(function () use ($item, $version, $u, $nota) {
            $numero = (int) $item->versiones()->max('numero') + 1;
            $v = Version::create(['item_id' => $item->id, 'numero' => $numero, 'nota' => $nota] + $version);
            $ext = self::extension($item->nombre);
            $item->update(['version_id' => $v->id, 'tamano' => $v->tamano, 'mime' => $v->mime, 'ext' => $ext, 'clase' => self::clase($ext),
                'actualizado_por' => $u->id, 'vista_estado' => 'pendiente', 'meta' => null]);
            File::deleteDirectory($this->dirVistas($item));
            $this->evento($item, $u, 'version', 'Versión '.$numero.($nota ? ' · '.$nota : ''));
            ProcesarVistaDriver::dispatch($item->id)->onQueue('driver')->afterCommit();

            return $item->fresh();
        });
    }

    public function restaurarVersion(Item $item, Version $v, User $u): Item
    {
        abort_unless($v->item_id === $item->id, 404);
        $copia = $this->guardarArchivo($this->absoluta($v->ruta), $item->nombre, $u, true);

        return $this->nuevaVersion($item, $copia, $u, 'Restaurada de la versión '.$v->numero);
    }

    public function eliminarVersion(Item $item, Version $v, User $u): void
    {
        abort_unless($v->item_id === $item->id, 404);
        if ($v->id === $item->version_id) {
            throw new RuntimeException('No puede eliminar la versión actual.');
        }
        File::delete($this->absoluta($v->ruta));
        $v->delete();
        $this->evento($item, $u, 'version', 'Versión '.$v->numero.' eliminada');
    }

    // ───────────── organizar ─────────────

    public function renombrar(Item $i, string $nombre, User $u): Item
    {
        $nombre = self::limpiarNombre($nombre);
        if ($i->tipo === 'archivo' && !self::extension($nombre) && $i->ext) {
            $nombre .= '.'.$i->ext; // si quitó la extensión, se conserva
        }
        $anterior = $i->nombre;
        $nombre = $this->nombreLibre($i->parent_id, $i->owner_id, $nombre, $i->id);
        $ext = $i->tipo === 'archivo' ? self::extension($nombre) : null;
        $i->update(['nombre' => $nombre, 'actualizado_por' => $u->id] + ($i->tipo === 'archivo' ? ['ext' => $ext, 'clase' => self::clase($ext)] : []));
        $this->evento($i, $u, 'renombrar', $anterior.' → '.$nombre);

        return $i;
    }

    public function mover(Item $i, ?Item $destino, User $u): Item
    {
        if ($destino && ($destino->id === $i->id || in_array($i->id, $destino->ancestrosIds(), true))) {
            throw new RuntimeException('No se puede mover una carpeta dentro de sí misma.');
        }
        if ($destino && !$destino->esCarpeta()) {
            throw new RuntimeException('El destino debe ser una carpeta.');
        }
        if ($i->parent_id === $destino?->id) {
            return $i;
        }
        $i->update(['parent_id' => $destino?->id, 'nombre' => $this->nombreLibre($destino?->id, $i->owner_id, $i->nombre, $i->id), 'actualizado_por' => $u->id]);
        $this->evento($i, $u, 'mover', 'A «'.($destino?->nombre ?? 'Mi unidad').'»');

        return $i;
    }

    public function copiar(Item $i, ?Item $destino, User $u, int $profundidad = 0): Item
    {
        if ($profundidad > 40) {
            throw new RuntimeException('La carpeta tiene demasiados niveles para copiarla.');
        }
        if ($i->esCarpeta()) {
            if ($destino && in_array($i->id, $destino->ancestrosIds(), true)) {
                throw new RuntimeException('No se puede copiar una carpeta dentro de sí misma.');
            }
            $nueva = $this->crearCarpeta($u, $destino, $profundidad === 0 && $destino?->id === $i->parent_id ? 'Copia de '.$i->nombre : $i->nombre, $i->color);
            foreach ($i->hijos()->vivos()->get() as $h) {
                $this->copiar($h, $nueva, $u, $profundidad + 1);
            }

            return $nueva;
        }
        $v = $i->version;
        $this->asegurarEspacio((int) $v->tamano);
        $datos = $this->guardarArchivo($this->absoluta($v->ruta), $i->nombre, $u, true);
        $nombre = $profundidad === 0 && $destino?->id === $i->parent_id ? 'Copia de '.$i->nombre : $i->nombre;
        $copia = $this->crearArchivo($u, $destino, $nombre, $datos, false);
        // Las vistas ya generadas se copian para no volver a procesar (videos largos).
        if (File::isDirectory($this->dirVistas($i))) {
            File::copyDirectory($this->dirVistas($i), $this->dirVistas($copia));
            $copia->update(['meta' => $i->meta, 'vista_estado' => $i->vista_estado]);
        } else {
            ProcesarVistaDriver::dispatch($copia->id)->onQueue('driver');
        }

        return $copia;
    }

    // ───────────── papelera ─────────────

    public function aPapelera(Item $i, User $u): void
    {
        $ahora = now();
        $ids = array_merge([$i->id], $i->descendientesIds());
        Item::whereIn('id', $ids)->whereNull('eliminado_en')->update(['eliminado_en' => $ahora, 'eliminado_raiz_id' => $i->id]);
        $this->evento($i, $u, 'papelera', null);
    }

    public function restaurar(Item $i, User $u): Item
    {
        // Si su carpeta también está en la papelera, vuelve a la raíz.
        $padre = $i->parent_id ? Item::find($i->parent_id) : null;
        $parent = $padre && !$padre->eliminado_en ? $padre->id : null;
        Item::where('eliminado_raiz_id', $i->id)->update(['eliminado_en' => null, 'eliminado_raiz_id' => null]);
        $i->refresh();
        $i->update(['parent_id' => $parent, 'nombre' => $this->nombreLibre($parent, $i->owner_id, $i->nombre, $i->id)]);
        $this->evento($i, $u, 'restaurar', null);

        return $i;
    }

    public function eliminarDefinitivo(Item $i): void
    {
        $ids = array_merge([$i->id], $i->descendientesIds());
        foreach (Item::whereIn('id', $ids)->get() as $x) {
            foreach ($x->versiones as $v) {
                File::delete($this->absoluta($v->ruta));
            }
            File::deleteDirectory($this->dirVistas($x));
        }
        // Las llaves foráneas borran en cascada lo que está adentro, sus versiones, permisos y enlaces.
        Item::whereKey($i->id)->delete();
    }

    /** Borra lo que lleva más de 30 días en la papelera y las subidas abandonadas. */
    public function limpiar(): array
    {
        $n = 0;
        foreach (Item::whereNotNull('eliminado_en')->whereColumn('eliminado_raiz_id', 'id')->where('eliminado_en', '<', now()->subDays(self::DIAS_PAPELERA))->get() as $i) {
            $this->eliminarDefinitivo($i);
            $n++;
        }
        $s = 0;
        foreach (Subida::where('updated_at', '<', now()->subDay())->get() as $sub) {
            $this->cancelarSubida($sub);
            $s++;
        }

        return ['papelera' => $n, 'subidas' => $s];
    }

    // ───────────── descarga múltiple ─────────────

    /**
     * Arma un ZIP temporal con los elementos (y el contenido de las carpetas).
     *
     * @param  callable(Item): bool  $permitido
     */
    public function zip(iterable $items, callable $permitido): string
    {
        File::ensureDirectoryExists($this->raiz().'/zip', 0700);
        $ruta = $this->raiz().'/zip/'.Str::uuid().'.zip';
        $z = new ZipArchive();
        if ($z->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo preparar el ZIP.');
        }
        $total = 0;
        $agregar = function (Item $i, string $prefijo) use (&$agregar, $z, $permitido, &$total) {
            if ($i->eliminado_en || !$permitido($i)) {
                return;
            }
            if ($i->esCarpeta()) {
                $z->addEmptyDir($prefijo.$i->nombre);
                foreach ($i->hijos()->vivos()->orderBy('nombre')->get() as $h) {
                    $agregar($h, $prefijo.$i->nombre.'/');
                }

                return;
            }
            $v = $i->version;
            if ($v && is_file($this->absoluta($v->ruta))) {
                $total += $v->tamano;
                if ($total > 20 * 1024 ** 3) {
                    throw new RuntimeException('La descarga supera 20 GB. Descargue por partes.');
                }
                $z->addFile($this->absoluta($v->ruta), $prefijo.$i->nombre);
                $z->setCompressionName($prefijo.$i->nombre, in_array($i->clase, ['video', 'audio', 'imagen', 'comprimido'], true) ? ZipArchive::CM_STORE : ZipArchive::CM_DEFLATE);
            }
        };
        foreach ($items as $i) {
            $agregar($i, '');
        }
        if ($z->numFiles === 0) {
            $z->addFromString('LEAME.txt', 'No hay archivos para descargar.');
        }
        $z->close();

        return $ruta;
    }

    // ───────────── historial ─────────────

    public function evento(?Item $i, ?User $u, string $accion, ?string $detalle = null, ?int $enlaceId = null): void
    {
        $r = request();
        Evento::create([
            'item_id' => $i?->id, 'enlace_id' => $enlaceId, 'user_id' => $u?->id, 'accion' => $accion,
            'detalle' => $detalle ? Str::limit($detalle, 250, '…') : null,
            'ip' => $r?->ip(), 'agente' => $r ? Str::limit((string) $r->userAgent(), 250, '') : null, 'created_at' => now(),
        ]);
    }

    public function peso(int $b): string
    {
        foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $k => $u) {
            if ($b < 1024 ** ($k + 1) || $u === 'TB') {
                return ($k ? number_format($b / 1024 ** $k, $k > 1 ? 1 : 0, ',', '.') : $b).' '.$u;
            }
        }

        return $b.' B';
    }
}
