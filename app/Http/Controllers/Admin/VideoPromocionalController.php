<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerarVideoPromocional;
use App\Models\Configuracion;
use App\Services\VideosPromocionales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VideoPromocionalController extends Controller
{
    public function index(Request $request, VideosPromocionales $videos)
    {
        $usuario = (int) $request->user()->getKey();
        $tipo=$request->validate(['tipo'=>'nullable|in:tutorial,oferta_gratis'])['tipo']??'tutorial';
        $actual = $videos->ultimo($usuario,$tipo);
        $enCurso=$videos->enCurso($usuario);
        $ocupado=$enCurso && in_array($enCurso['estado'],['pendiente','procesando'],true) && $enCurso['actualizado']>=now()->subMinutes(20)->getTimestamp();
        $abierto = (bool) Configuracion::actualSegura()?->registro_abierto;

        return response()->view('admin.video-promocional.index', compact('actual', 'abierto','tipo','ocupado'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, VideosPromocionales $videos)
    {
        $opciones=$request->validate(['tipo'=>'nullable|in:tutorial,oferta_gratis','promotor'=>'nullable|required_if:tipo,oferta_gratis|string|max:80','contacto'=>'nullable|required_if:tipo,oferta_gratis|string|max:120']);
        if (($opciones['tipo']??'tutorial')==='tutorial' && !Configuracion::actualSegura()?->registro_abierto) {
            throw ValidationException::withMessages(['general' => 'Abra el registro público antes de generar el tutorial.']);
        }

        $usuario = (int) $request->user()->getKey();
        Cache::lock('video-promocional:'.$usuario, 20)->block(3, function () use ($usuario, $videos,$opciones) {
            $ultimo = $videos->enCurso($usuario);
            if ($ultimo && in_array($ultimo['estado'], ['pendiente', 'procesando'], true)
                && $ultimo['actualizado'] >= now()->subMinutes(20)->getTimestamp()) {
                return;
            }

            $id = (string) Str::uuid();
            $videos->actualizar($usuario, $id, 'pendiente',$opciones);
            try {
                Bus::dispatch(new GenerarVideoPromocional($usuario, $id,$opciones));
            } catch (\Throwable $error) {
                report($error);
                $videos->actualizar($usuario, $id, 'error');
                throw ValidationException::withMessages(['general' => 'No se pudo poner la generación en cola.']);
            }
        });

        return redirect()->route('admin.video-promocional.index',($opciones['tipo']??'tutorial')==='oferta_gratis'?['tipo'=>'oferta_gratis']:[]);
    }

    public function estado(Request $request, VideosPromocionales $videos, string $video)
    {
        $actual = $videos->estado((int) $request->user()->getKey(), $video);
        abort_unless($actual, 404);
        if ($actual['estado'] === 'listo') {
            $actual['vista'] = route('admin.video-promocional.archivo', $video);
            $actual['descarga'] = route('admin.video-promocional.archivo', [$video, 'descargar' => 1]);
        }

        return response()->json($actual)->header('Cache-Control', 'private, no-store');
    }

    public function archivo(Request $request, VideosPromocionales $videos, string $video)
    {
        $usuario = (int) $request->user()->getKey();
        abort_unless(($videos->estado($usuario, $video)['estado'] ?? null) === 'listo', 404);
        $ruta = $videos->carpeta($usuario, $video).'/video.mp4';
        abort_unless(is_file($ruta), 404);
        $cabeceras = ['Cache-Control' => 'private, no-store', 'Content-Type' => 'video/mp4', 'X-Content-Type-Options' => 'nosniff'];

        $nombre=($videos->estado($usuario,$video)['tipo']??'tutorial')==='oferta_gratis'?'Mi-CV-Servicio-Gratis.mp4':'Mi-CV-Tutorial.mp4';
        return $request->boolean('descargar')
            ? response()->download($ruta, $nombre, $cabeceras)
            : response()->file($ruta, $cabeceras);
    }
}
