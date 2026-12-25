<?php
namespace Tests\Feature;
use App\Models\{User,TikTokCuenta,TikTokComentario};
use App\Services\TikTokDiagnostico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class TikTokDiagnosticoTest extends TestCase{
    use RefreshDatabase;
    public function test_vista_admin_explica_fuente_principal_y_diagnostico_sin_iniciar_red():void{
        $this->withoutMiddleware([\App\Http\Middleware\CorreoVerificado::class,\App\Http\Middleware\AceptaTerminos::class]);
        $u=User::create(['usuario'=>'diag','name'=>'Admin','email'=>'diag@example.test','password'=>'Prueba123456','rol'=>'admin','activo'=>true]);$this->actingAs($u);
        $c=TikTokCuenta::create(['usuario'=>'jenygonzalezofc','monitorear'=>true,'estado'=>'error']);$c->fuentes()->create(['usuario'=>'araselis.rodrguez02','orden'=>0]);
        $this->get(route('admin.tiktok.diagnostico',$c))->assertOk()->assertSee('Perfil principal')->assertSee('jenygonzalezofc')->assertSee('araselis.rodrguez02')->assertSee('Ejecutar comprobación');
        $this->otroAdmin();$u->update(['rol'=>'cliente']);$this->actingAs($u->refresh())->get(route('admin.tiktok.diagnostico',$c))->assertForbidden();
    }
    public function test_flujo_envia_progreso_y_no_modifica_capturas_o_configuracion():void{
        $this->withoutMiddleware([\App\Http\Middleware\CorreoVerificado::class,\App\Http\Middleware\AceptaTerminos::class]);
        $u=User::create(['usuario'=>'diag2','name'=>'Admin','email'=>'diag2@example.test','password'=>'Prueba123456','rol'=>'admin','activo'=>true]);$this->actingAs($u);
        $c=TikTokCuenta::create(['usuario'=>'jenygonzalezofc','monitorear'=>true,'estado'=>'error']);
        $this->app->instance(TikTokDiagnostico::class,new class extends TikTokDiagnostico{public function eventos(string $usuario):\Generator{yield ['v'=>1,'tipo'=>'inicio','usuario'=>$usuario];yield ['v'=>1,'tipo'=>'respuesta','http'=>200,'resultado'=>'html_sin_perfil'];yield ['v'=>1,'tipo'=>'fin'];}});
        $r=$this->postJson(route('admin.tiktok.diagnostico.ejecutar',$c),['usuario'=>$c->usuario]);$r->assertOk()->assertHeader('X-Accel-Buffering','no');$this->assertStringContainsString('html_sin_perfil',$r->streamedContent());
        $this->assertSame(0,TikTokComentario::count());$this->assertSame('error',$c->fresh()->estado);$this->assertTrue($c->fresh()->monitorear);
        $this->postJson(route('admin.tiktok.diagnostico.ejecutar',$c),['usuario'=>'otro_usuario'])->assertUnprocessable();
    }
    public function test_urls_firmadas_quedan_en_canal_interno_y_no_salen_al_reporte():void{
        $dir=sys_get_temp_dir().'/micv-diag-'.bin2hex(random_bytes(6));mkdir($dir,0700);$python=$dir.'/python';
        $interno=['v'=>1,'tipo'=>'fuentes_video_internas','fuentes'=>[['calidad'=>'sd','url'=>'https://edge.tiktokcdn.com/v.flv?sign=SECRETO']]];
        $publico=['v'=>1,'tipo'=>'fin'];file_put_contents($python,"#!/usr/bin/python3\nprint(".json_encode(json_encode($interno)).")\nprint(".json_encode(json_encode($publico)).")\n");chmod($python,0700);config(['tiktok.python'=>$python]);
        try{$d=new TikTokDiagnostico;$eventos=iterator_to_array($d->eventos('demo'));$this->assertSame([$publico],$eventos);$this->assertStringNotContainsString('SECRETO',json_encode($eventos));$this->assertCount(1,$d->fuentesVideo());
            file_put_contents($python,"#!/usr/bin/python3\nprint(".json_encode(json_encode($publico)).")\n");iterator_to_array($d->eventos('demo'));$this->assertSame([],$d->fuentesVideo());
        }finally{unlink($python);rmdir($dir);}
    }

}
