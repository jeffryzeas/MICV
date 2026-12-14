<?php

namespace App\Services\ImportarCv;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\CvImportacion;
use App\Models\User;
use App\Services\ClienteGuardar;
use App\Support\Archivos;
use App\Support\Documentos;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Importa un CV (PDF o imagen): lo lee, arma los datos y registra al cliente.
 * Si falta algo obligatorio (cédula, fecha de nacimiento…) queda «por revisar» con
 * el formulario ya lleno; nunca se guarda un cliente con datos incompletos.
 */
class Importador
{
    public function __construct(private Lector $lector, private Analizador $analizador, private ClienteGuardar $guardar)
    {
    }

    public function importar(UploadedFile $archivo, User $u): CvImportacion
    {
        $nombreArchivo = mb_substr(preg_replace('/[^\p{L}\p{N} ._()\-]/u', '', $archivo->getClientOriginalName()) ?: 'cv', 0, 200);
        $leido = $this->lector->leer($archivo->getRealPath(), strtolower($archivo->getClientOriginalExtension() ?: $archivo->extension()));
        $fotoTmp = $leido['foto'];
        try {
            if (mb_strlen(preg_replace('/\s+/u', '', $leido['texto'])) < 40) {
                throw new RuntimeException('No se encontró texto en el archivo. Si es una foto, que se vea nítida y derecha.');
            }
            $paisDefecto = $u->cyber?->pais ?: null;
            $r = $this->analizador->analizar($leido['texto'], $nombreArchivo, $paisDefecto);
            $datos = $r['datos'];
            $base = [
                'user_id' => $u->id,
                'cyber_id' => $u->esAdmin() ? null : $u->cyber_id,
                'archivo' => $nombreArchivo,
                'nombre' => $r['nombre'] ? mb_substr($r['nombre'], 0, 200) : null,
                'metodo' => $leido['metodo'],
            ];

            // ¿Ya está en el sistema? No se toca: un CV viejo no debe pisar datos nuevos.
            if (!empty($datos['tipo_documento']) && !empty($datos['numero_documento'])) {
                $numero = Documentos::limpiar($datos['tipo_documento'], $datos['numero_documento']);
                $existente = Cliente::where('tipo_documento', $datos['tipo_documento'])->where('numero_documento', $numero)->first();
                if ($existente) {
                    return CvImportacion::create([
                        'estado' => 'existia', 'cliente_id' => $existente->id,
                        'nombre' => $existente->nombreCompleto(),
                        'faltan' => $existente->esVisiblePara($u) ? null : ['Está registrado en otro negocio.'],
                    ] + $base);
                }
            }

            $req = Request::create('/clientes', 'POST', $datos);
            $req->setUserResolver(fn () => $u);
            if ($fotoTmp) {
                $req->files->set('foto', new UploadedFile($fotoTmp, 'foto.png', 'image/png', null, true));
            }
            try {
                $res = $this->guardar->registrar($req);
            } catch (ValidationException $e) {
                $foto = $fotoTmp ? $this->guardarFoto($fotoTmp) : null;

                return CvImportacion::create($base + [
                    'estado' => 'revisar',
                    'datos' => $datos,
                    'foto' => $foto,
                    'faltan' => $this->mensajes($e->errors()),
                ]);
            }
            $c = $res['cliente'];
            Actividad::registrar('cliente_importar', "#{$c->id} {$c->nombreCompleto()} ({$nombreArchivo})");

            return CvImportacion::create([
                'estado' => $res['ya_existia'] ? 'existia' : 'creado',
                'cliente_id' => $c->id,
                'nombre' => $c->nombreCompleto(),
                'faltan' => $r['avisos'] ?: null,
            ] + $base);
        } finally {
            if ($fotoTmp) {
                File::delete($fotoTmp);
            }
        }
    }

    /** Mensajes de validación → lista corta y clara de lo que falta. */
    private function mensajes(array $errores): array
    {
        if (isset($errores['tipo_documento']) || isset($errores['numero_documento'])) {
            $doc = isset($errores['numero_documento']) && !str_contains(implode(' ', $errores['numero_documento']), 'obligatorio')
                ? $errores['numero_documento'][0]
                : 'Falta el número de cédula o documento.';
            unset($errores['tipo_documento'], $errores['numero_documento']);
            $errores = ['documento' => [$doc]] + $errores;
        }

        return array_values(array_unique(array_merge(...array_values($errores))));
    }

    private function guardarFoto(string $ruta): ?string
    {
        try {
            return Archivos::guardarImagen(new UploadedFile($ruta, 'foto.png', 'image/png', null, true), 'importaciones-cv', 900);
        } catch (\Throwable) {
            return null;
        }
    }
}
