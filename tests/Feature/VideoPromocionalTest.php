<?php

namespace Tests\Feature;

use App\Jobs\GenerarVideoPromocional;
use App\Models\Configuracion;
use App\Models\User;
use App\Services\VideoPromocional;
use App\Services\VideosPromocionales;
use App\Support\Archivos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class VideoPromocionalTest extends TestCase
{
    public function test_oferta_gratis_permite_registro_cerrado_y_conserva_tutorial():void{
        $carpeta=storage_path('framework/testing/'.Str::uuid());$this->app->useStoragePath($carpeta);
        try{
            Queue::fake();Configuracion::actual()->update(['registro_abierto'=>false]);$a=$this->cuenta('ADMIN-OFERTA','admin');$this->actingAs($a);
            $videos=app(VideosPromocionales::class);$previo=(string)Str::uuid();$videos->actualizar($a->id,$previo,'listo');
            $this->get(route('admin.video-promocional.index',['tipo'=>'oferta_gratis']))->assertOk()->assertSee('CV gratis')->assertSee('promotor');
            $this->post(route('admin.video-promocional.store'),['tipo'=>'oferta_gratis','promotor'=>'Jeffry','contacto'=>'Contacto público'])->assertRedirect(route('admin.video-promocional.index',['tipo'=>'oferta_gratis']));
            Queue::assertPushed(GenerarVideoPromocional::class,fn($j)=>$j->opciones['tipo']==='oferta_gratis'&&$j->opciones['contacto']==='Contacto público');
            $oferta=$videos->ultimo($a->id,'oferta_gratis');$this->assertSame(5,$oferta['escenas']);$this->assertSame($previo,$videos->ultimo($a->id,'tutorial')['id']);
            $this->post(route('admin.video-promocional.store'),['tipo'=>'oferta_gratis','promotor'=>'Jeffry','contacto'=>'Contacto público'])->assertRedirect();Queue::assertPushed(GenerarVideoPromocional::class,1);
            $videos->actualizar($a->id,$oferta['id'],'listo');File::put($videos->carpeta($a->id,$oferta['id']).'/video.mp4','fixture');
            $this->get(route('admin.video-promocional.archivo',[$oferta['id'],'descargar'=>1]))->assertDownload('Mi-CV-Servicio-Gratis.mp4');
        }finally{File::deleteDirectory($carpeta);}
    }
    public function test_escenas_oferta_con_foto_no_requieren_registro_y_usar_contacto_validado():void{
        Storage::fake(Archivos::DISCO);Configuracion::actual()->update(['registro_abierto'=>false]);$this->actingAs($this->cuenta('ADMIN-GRATIS','admin'));
        $carpeta=storage_path('framework/testing/cine-'.Str::uuid());File::ensureDirectoryExists($carpeta);
        try{$m=new \ReflectionMethod(VideoPromocional::class,'prepararEscenas');$d=$m->invoke(app(VideoPromocional::class),$carpeta,['tipo'=>'oferta_gratis','promotor'=>'Jeffry','contacto'=>'Escríbame aquí']);
            $this->assertCount(5,$d['escenas']);$this->assertSame('Escríbame aquí',$d['escenas'][4]['subtitulo']);$this->assertStringContainsString('foto-wrap',File::get($carpeta.'/curriculum.html'));
            $this->assertSame([],Storage::disk(Archivos::DISCO)->allFiles('videos-promocionales'));
        }finally{File::deleteDirectory($carpeta);}
    }
    use RefreshDatabase;

    public function test_programa_una_sola_generacion_por_administrador(): void
    {
        $carpeta = storage_path('framework/testing/'.Str::uuid());
        $this->app->useStoragePath($carpeta);

        try {
            Queue::fake();
            Configuracion::actual()->update(['registro_abierto' => true]);
            $admin = $this->cuenta('ADMIN-VIDEO', 'admin');

            $ruta = route('admin.video-promocional.index');
            $this->actingAs($admin)->get($ruta)->assertOk()->assertSee('Generar video');
            $this->post(route('admin.video-promocional.store'))->assertRedirect($ruta);
            $this->post(route('admin.video-promocional.store'))->assertRedirect($ruta);

            Queue::assertPushedOn(VideoPromocional::COLA, GenerarVideoPromocional::class);
            Queue::assertPushed(GenerarVideoPromocional::class, 1);
            $estado = app(VideosPromocionales::class)->ultimo($admin->id);
            $this->getJson(route('admin.video-promocional.estado', $estado['id']))
                ->assertOk()->assertJsonPath('estado', 'pendiente');
            $this->get(route('admin.video-promocional.archivo', $estado['id']))->assertNotFound();
        } finally {
            File::deleteDirectory($carpeta);
        }
    }

    public function test_protege_el_modulo_y_el_archivo_de_otras_cuentas(): void
    {
        $carpeta = storage_path('framework/testing/'.Str::uuid());
        $this->app->useStoragePath($carpeta);

        try {
            $propietario = $this->cuenta('ADMIN-UNO', 'admin');
            $otro = $this->cuenta('ADMIN-DOS', 'admin');
            $cliente = $this->cuenta('CLIENTE-VIDEO', 'cliente');
            $cliente->forceFill(['email_verified_at' => now(), 'terminos_version' => '1.0'])->save();
            $id = (string) Str::uuid();
            $videos = app(VideosPromocionales::class);
            $videos->actualizar($propietario->id, $id, 'listo');
            File::put($videos->carpeta($propietario->id, $id).'/estado.json', json_encode(['id' => $id, 'estado' => 'listo', 'creado' => now()->getTimestamp(), 'actualizado' => now()->getTimestamp()]));
            $this->assertSame(100, $videos->estado($propietario->id, $id)['porcentaje']);
            File::put($videos->carpeta($propietario->id, $id).'/video.mp4', 'fixture');

            $descarga = route('admin.video-promocional.archivo', [$id, 'descargar' => 1]);
            $this->actingAs($cliente)->get(route('admin.video-promocional.index'))->assertForbidden();
            $this->actingAs($otro)->get($descarga)->assertNotFound();
            $this->actingAs($propietario)->get($descarga)->assertOk()->assertDownload('Mi-CV-Tutorial.mp4');
        } finally {
            File::deleteDirectory($carpeta);
        }
    }

    public function test_publica_progreso_real_sin_permitir_que_sobrescriba_el_estado_final(): void
    {
        $carpeta = storage_path('framework/testing/'.Str::uuid());
        $this->app->useStoragePath($carpeta);
        try {
            $admin = $this->cuenta('ADMIN-PROGRESO', 'admin');
            $videos = app(VideosPromocionales::class);
            $id = (string) Str::uuid();
            $videos->actualizar($admin->id, $id, 'pendiente');
            $this->travel(3)->seconds();
            $inicio = $videos->actualizar($admin->id, $id, 'procesando');
            $this->assertNotNull($inicio['iniciado']);
            File::put($videos->carpeta($admin->id, $id).'/progreso.json', json_encode([
                'etapa' => 'render', 'porcentaje' => 62,
                'mensaje' => 'Animando escena 5 de 10.', 'escena' => 5, 'escenas' => 10,
                'actualizado' => now()->getTimestamp() + 2, 'motor_voz' => 'piper',
                'estado' => 'listo', 'ruta_interna' => '/privado',
            ]));
            $this->actingAs($admin)->getJson(route('admin.video-promocional.estado', $id))
                ->assertOk()->assertJsonPath('estado', 'procesando')
                ->assertJsonPath('porcentaje', 62)->assertJsonPath('etapa', 'render')
                ->assertJsonPath('motor_voz', 'piper')->assertJsonMissingPath('ruta_interna');
            $fin = $videos->actualizar($admin->id, $id, 'listo');
            $this->assertSame(100, $fin['porcentaje']);
            $this->assertSame($inicio['iniciado'], $fin['iniciado']);
            $this->assertSame('completado', $videos->estado($admin->id, $id)['etapa']);
            $this->actingAs($admin)->get(route('admin.video-promocional.index'))
                ->assertOk()->assertSee('video-progreso')->assertSee('100%');
        } finally {
            File::deleteDirectory($carpeta);
        }
    }

    public function test_tolera_progreso_invalido_y_limita_el_porcentaje_hasta_la_publicacion(): void
    {
        $carpeta = storage_path('framework/testing/'.Str::uuid());
        $this->app->useStoragePath($carpeta);
        try {
            $videos = app(VideosPromocionales::class);
            $id = (string) Str::uuid();
            $videos->actualizar(1, $id, 'procesando');
            $ruta = $videos->carpeta(1, $id).'/progreso.json';
            File::put($ruta, '{');
            $this->assertSame(1, $videos->estado(1, $id)['porcentaje']);
            File::put($ruta, '{"porcentaje":150,"etapa":"exportacion"}');
            $this->assertSame(99, $videos->estado(1, $id)['porcentaje']);
            $error = $videos->actualizar(1, $id, 'error');
            $this->assertSame(99, $error['porcentaje']);
            $this->assertSame('error', $videos->estado(1, $id)['estado']);
        } finally {
            File::deleteDirectory($carpeta);
        }
    }

    public function test_prepara_cv_lateral_con_foto_sin_crear_cuentas_ni_dejar_fotos_temporales(): void
    {
        Storage::fake(Archivos::DISCO);
        Configuracion::actual()->update(['registro_abierto' => true]);
        $admin = $this->cuenta('ADMIN-CINE', 'admin');
        $this->actingAs($admin);
        $cantidad = User::count();
        $carpeta = storage_path('framework/testing/cine-'.Str::uuid());
        File::ensureDirectoryExists($carpeta);
        try {
            $metodo = new \ReflectionMethod(VideoPromocional::class, 'prepararEscenas');
            $datos = $metodo->invoke(app(VideoPromocional::class), $carpeta);
            $this->assertCount(VideoPromocional::ESCENAS, $datos['escenas']);
            $this->assertStringStartsWith('data:image/png;base64,', $datos['foto']);
            $html = File::get($carpeta.'/curriculum.html');
            $this->assertStringContainsString('<aside class="lat">', $html);
            $this->assertStringContainsString('<div class="foto-wrap"><img', $html);
            $this->assertStringContainsString('data:image/png;base64,', $html);
            $this->assertStringNotContainsString('Lorem ipsum dolor sit amet', $html);
            $this->assertStringContainsString('const tieneFoto = true', File::get($carpeta.'/panel.html'));
            $this->assertSame($cantidad, User::count());
            $this->assertSame($admin->id, auth()->id());
            $this->assertSame([], Storage::disk(Archivos::DISCO)->allFiles('videos-promocionales'));
        } finally {
            File::deleteDirectory($carpeta);
        }
    }

    private function cuenta(string $usuario, string $rol): User
    {
        return User::create([
            'usuario' => $usuario,
            'name' => $usuario,
            'email' => strtolower($usuario).'@example.com',
            'password' => 'UnaClaveCompleja123',
            'rol' => $rol,
            'activo' => true,
        ]);
    }
}
