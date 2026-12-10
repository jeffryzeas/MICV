<?php

namespace App\Services;

use App\Models\User;
use App\Support\HerramientasPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Trabajos de Herramientas PDF: cada trabajo es una carpeta privada con los archivos
 * subidos (entrada/), las vistas previas (vista/) y los resultados (salida/{corrida}/).
 * Se borran solos a las pocas horas (pdf:limpiar).
 */
class MotorPdf
{
    public function raiz(): string
    {
        return storage_path('app/private/pdf');
    }

    public function crear(User $u): string
    {
        $id = (string) Str::uuid();
        $dir = $this->dir($id);
        File::ensureDirectoryExists($dir.'/entrada', 0700);
        $this->guardarMeta($id, ['user_id' => $u->id, 'creado' => now()->timestamp, 'archivos' => []]);

        return $id;
    }

    public function dir(string $id): string
    {
        if (!Str::isUuid($id)) {
            throw new RuntimeException('Trabajo no válido.');
        }

        return $this->raiz().'/'.$id;
    }

    /** Devuelve los datos del trabajo si existe y es del usuario; si no, null. */
    public function meta(string $id, User $u): ?array
    {
        if (!Str::isUuid($id) || !is_file($f = $this->dir($id).'/meta.json')) {
            return null;
        }
        $m = json_decode((string) file_get_contents($f), true);

        return is_array($m) && (int) ($m['user_id'] ?? 0) === (int) $u->id ? $m : null;
    }

    private function guardarMeta(string $id, array $meta): void
    {
        file_put_contents($this->dir($id).'/meta.json', json_encode($meta, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /** Familia real del archivo según su contenido (no solo la extensión). */
    public function familia(UploadedFile $f): ?string
    {
        $ext = strtolower($f->getClientOriginalExtension());
        $cabeza = (string) @file_get_contents($f->getRealPath(), false, null, 0, 1024);
        foreach (HerramientasPdf::EXTENSIONES as $familia => $exts) {
            if (!in_array($ext, $exts, true)) {
                continue;
            }

            return match ($familia) {
                'pdf' => str_contains($cabeza, '%PDF-') ? 'pdf' : null,
                'imagen' => @getimagesize($f->getRealPath()) ? 'imagen' : null,
                'office' => $this->pareceOffice($ext, $cabeza) ? 'office' : null,
            };
        }

        return null;
    }

    private function pareceOffice(string $ext, string $cabeza): bool
    {
        return match ($ext) {
            'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp' => str_starts_with($cabeza, "PK\x03\x04"),
            'doc', 'xls', 'ppt' => str_starts_with($cabeza, "\xD0\xCF\x11\xE0"),
            'rtf' => str_starts_with(ltrim($cabeza), '{\\rtf'),
            'txt' => !str_contains($cabeza, "\0"),
            default => false,
        };
    }

    /** Guarda un archivo subido en el trabajo y devuelve su ficha. */
    public function agregar(string $id, User $u, UploadedFile $f): array
    {
        $meta = $this->meta($id, $u) ?? throw new RuntimeException('El trabajo ya no existe. Vuelva a empezar.');
        if (count($meta['archivos']) >= config('pdf.max_archivos')) {
            throw new RuntimeException('Llegó al máximo de '.config('pdf.max_archivos').' archivos por trabajo.');
        }
        $familia = $this->familia($f) ?? throw new RuntimeException('«'.$f->getClientOriginalName().'» no es un PDF, imagen o documento válido.');
        $aid = Str::lower(Str::random(12));
        $ext = strtolower($f->getClientOriginalExtension());
        $f->move($this->dir($id).'/entrada', $aid.'.'.$ext);
        $nombre = Str::limit(trim(preg_replace('/[\x00-\x1F\/\\\\]+/u', '', $f->getClientOriginalName())) ?: 'archivo.'.$ext, 120, '');
        $ficha = ['id' => $aid, 'nombre' => $nombre, 'familia' => $familia, 'ext' => $ext, 'tamano' => filesize($this->dir($id).'/entrada/'.$aid.'.'.$ext), 'paginas' => null];
        $meta['archivos'][] = $ficha;
        $this->guardarMeta($id, $meta);

        return $ficha;
    }

    /** Copia un resultado de otro trabajo como archivo nuevo (para seguir editándolo). */
    public function agregarDesdeRuta(string $id, User $u, string $ruta, string $nombre): array
    {
        $meta = $this->meta($id, $u) ?? throw new RuntimeException('El trabajo ya no existe.');
        $aid = Str::lower(Str::random(12));
        File::copy($ruta, $this->dir($id).'/entrada/'.$aid.'.pdf');
        $ficha = ['id' => $aid, 'nombre' => $nombre, 'familia' => 'pdf', 'ext' => 'pdf', 'tamano' => filesize($ruta), 'paginas' => null];
        $meta['archivos'][] = $ficha;
        $this->guardarMeta($id, $meta);

        return $ficha;
    }

    public function quitar(string $id, User $u, string $aid): void
    {
        $meta = $this->meta($id, $u) ?? throw new RuntimeException('El trabajo ya no existe.');
        $meta['archivos'] = array_values(array_filter($meta['archivos'], function ($a) use ($id, $aid) {
            if ($a['id'] !== $aid) {
                return true;
            }
            File::delete($this->dir($id).'/entrada/'.$a['id'].'.'.$a['ext']);

            return false;
        }));
        $this->guardarMeta($id, $meta);
    }

    public function archivo(array $meta, string $aid): ?array
    {
        foreach ($meta['archivos'] as $a) {
            if ($a['id'] === $aid) {
                return $a;
            }
        }

        return null;
    }

    public function ruta(string $id, array $a): string
    {
        return $this->dir($id).'/entrada/'.$a['id'].'.'.$a['ext'];
    }

    /** Vistas previas de un PDF del trabajo. */
    public function vistas(string $id, User $u, string $aid, int $ancho = 260, ?int $solo = null, ?int $limite = null): array
    {
        $meta = $this->meta($id, $u) ?? throw new RuntimeException('El trabajo ya no existe.');
        $a = $this->archivo($meta, $aid);
        if (!$a || $a['familia'] !== 'pdf') {
            throw new RuntimeException('Ese archivo no es un PDF.');
        }
        $dir = $this->dir($id).'/vista';
        File::ensureDirectoryExists($dir, 0700);
        $op = array_filter(['ancho' => $ancho, 'prefijo' => $aid, 'solo' => $solo, 'limite' => $limite], fn ($v) => $v !== null);
        $r = $this->ejecutar('miniaturas', [$this->ruta($id, $a)], $dir, $op);
        if ($solo === null && $a['paginas'] === null) {
            foreach ($meta['archivos'] as &$x) {
                if ($x['id'] === $aid) {
                    $x['paginas'] = $r['paginas'];
                }
            }
            unset($x);
            $this->guardarMeta($id, $meta);
        }

        return $r;
    }

    /**
     * Ejecuta una operación sobre archivos del trabajo; devuelve [corrida, resultado del motor].
     *
     * @param  list<array>  $archivos  fichas, en el orden en que se procesan
     */
    public function procesar(string $id, string $operacion, array $archivos, array $opciones): array
    {
        $corrida = Str::lower(Str::random(10));
        $salida = $this->dir($id).'/salida/'.$corrida;
        File::ensureDirectoryExists($salida, 0700);
        $rutas = array_map(fn ($a) => $this->ruta($id, $a), $archivos);
        if ($archivos) {
            $opciones['nombre'] ??= $archivos[0]['nombre'];
            $opciones['nombres'] = array_combine($rutas, array_column($archivos, 'nombre'));
        }
        $r = $this->ejecutar($operacion, $rutas, $salida, $opciones);

        return [$corrida, $r];
    }

    public function resultado(string $id, string $corrida, string $archivo): ?string
    {
        if (!preg_match('/^[a-z0-9]{10}$/', $corrida) || $archivo !== basename($archivo) || str_starts_with($archivo, '.')) {
            return null;
        }
        $ruta = $this->dir($id).'/salida/'.$corrida.'/'.$archivo;

        return is_file($ruta) ? $ruta : null;
    }

    public function vista(string $id, string $imagen): ?string
    {
        if (!preg_match('/^[a-z0-9]{12}-\d+-\d+-\d+\.png$/', $imagen)) {
            return null;
        }
        $ruta = $this->dir($id).'/vista/'.$imagen;

        return is_file($ruta) ? $ruta : null;
    }

    /** Llama al motor Python y devuelve su respuesta; lanza RuntimeException con el mensaje para el usuario. */
    public function ejecutar(string $operacion, array $entradas, string $salida, array $opciones = []): array
    {
        $python = (string) config('pdf.python');
        if (!is_file($python) || !is_executable($python)) {
            throw new RuntimeException('Las herramientas PDF no están instaladas en el servidor. Ejecute: sudo bash bin/instalar-pdf.sh');
        }
        $args = [$python, '-I', config('pdf.script'), $operacion, '--salida', $salida, '--opciones', json_encode($opciones, JSON_UNESCAPED_UNICODE)];
        foreach ($entradas as $e) {
            array_push($args, '--entrada', $e);
        }
        $env = ['MICV_PDF_MAX_PAGINAS' => (string) config('pdf.max_paginas'), 'MICV_PDF_MEMORIA_MB' => (string) config('pdf.memoria_mb'), 'PYTHONIOENCODING' => 'utf-8'];
        if (config('pdf.soffice')) {
            $env['MICV_SOFFICE'] = (string) config('pdf.soffice');
        }
        $p = new Process($args, base_path(), $env, null, config('pdf.tiempo'));
        try {
            $p->run();
        } catch (ProcessTimedOutException) {
            throw new RuntimeException('El proceso tardó demasiado. Pruebe con un archivo más pequeño o con menos páginas.');
        }
        $lineas = array_filter(explode("\n", trim($p->getOutput())));
        $r = json_decode((string) end($lineas), true);
        if (!is_array($r)) {
            report(new RuntimeException('Herramientas PDF ('.$operacion.'): '.Str::limit($p->getErrorOutput().$p->getOutput(), 800)));
            throw new RuntimeException('No se pudo procesar el archivo.');
        }
        if (empty($r['ok'])) {
            if ($p->getErrorOutput() !== '') {
                report(new RuntimeException('Herramientas PDF ('.$operacion.'): '.Str::limit($p->getErrorOutput(), 800)));
            }
            throw new RuntimeException((string) ($r['error'] ?? 'No se pudo procesar el archivo.'));
        }

        return $r;
    }

    /** Borra los trabajos más viejos que el límite configurado. */
    public function limpiar(?int $horas = null): int
    {
        $limite = now()->subHours($horas ?? config('pdf.horas'))->timestamp;
        $n = 0;
        File::ensureDirectoryExists($this->raiz(), 0700);
        foreach (File::directories($this->raiz()) as $d) {
            $meta = @json_decode((string) @file_get_contents($d.'/meta.json'), true);
            $creado = (int) ($meta['creado'] ?? @filemtime($d));
            if ($creado < $limite) {
                File::deleteDirectory($d);
                $n++;
            }
        }

        return $n;
    }
}
