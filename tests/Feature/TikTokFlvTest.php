<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\TikTokRetransmision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt,File,Storage};
use Tests\TestCase;

class TikTokFlvTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    protected function setUp():void{
        parent::setUp();Storage::fake('local');config(['tiktok.directorio'=>Storage::disk('local')->path('tiktok')]);
        $this->withoutMiddleware([\App\Http\Middleware\CorreoVerificado::class,\App\Http\Middleware\AceptaTerminos::class]);
        $this->admin=User::create(['usuario'=>'flv_admin','name'=>'Admin','email'=>'flv@example.test','password'=>'Prueba123456','rol'=>'admin','activo'=>true]);$this->actingAs($this->admin);
    }
    private function ticket():array{return app(TikTokRetransmision::class)->registrar('https://edge.tiktokcdn.com/live.flv?sign=SECRETO',$this->admin->id,false);}
    private function dir(string $id):string{return config('tiktok.directorio').'/visor-flv/'.$id;}
    public function test_origen_cifrado_rutas_privadas_y_estado_no_exponen_firma():void{
        $t=$this->ticket();$dir=$this->dir($t['id']);$this->assertStringNotContainsString('SECRETO',file_get_contents($dir.'/origen.enc'));
        $this->assertStringContainsString('SECRETO',Crypt::decryptString(file_get_contents($dir.'/origen.enc')));
        $r=$this->getJson($t['estado_url'])->assertOk()->assertJsonPath('estado','en_cola')->assertJsonPath('disponible',false);$this->assertStringNotContainsString('SECRETO',$r->getContent());
        $otro=User::create(['usuario'=>'flv_otro','name'=>'Otro','email'=>'otro@example.test','password'=>'Prueba123456','rol'=>'admin','activo'=>true]);$this->actingAs($otro)->getJson($t['estado_url'])->assertNotFound();
        $otro->update(['rol'=>'cliente']);$this->actingAs($otro->refresh())->getJson($t['estado_url'])->assertForbidden();
    }
    public function test_manifiesto_y_segmentos_se_sirven_solo_con_rutas_del_sistema():void{
        $t=$this->ticket();$dir=$this->dir($t['id']);file_put_contents($dir.'/index.m3u8',"#EXTM3U\n#EXT-X-TARGETDURATION:2\n#EXTINF:2,\nseg-000001.ts\n");file_put_contents($dir.'/seg-000001.ts','video');
        $r=$this->get($t['manifest_url'])->assertOk();$this->assertStringNotContainsString('tiktokcdn.com',$r->getContent());$this->assertStringContainsString(route('admin.tiktok.flv.segmento',[$t['id'],'seg-000001.ts']),$r->getContent());
        $this->get(route('admin.tiktok.flv.segmento',[$t['id'],'seg-000001.ts']))->assertOk()->assertHeader('Content-Type','video/mp2t');
        $this->get(route('admin.tiktok.flv.segmento',[$t['id'],'origen.enc']))->assertNotFound();
        $this->postJson($t['detener_url'])->assertOk();$this->assertFileExists($dir.'/detener');
    }
    public function test_no_existe_entrada_manual_y_servicio_rechaza_origenes_ajenos():void{
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.tiktok.flv.crear'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.tiktok.flv.activar'));
        foreach(['https://127.0.0.1/v.flv','https://edge.tiktokcdn.com/v.m3u8','https://edge.tiktokcdn.com.evil.test/v.flv']as$url){
            try{app(TikTokRetransmision::class)->registrar($url,$this->admin->id);$this->fail('Origen rechazado');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(422,$e->getStatusCode());}
        }
        $this->assertDirectoryDoesNotExist(config('tiktok.directorio').'/visor-flv');
    }
    public function test_caducidad_y_limpieza_no_borran_historial_ajeno():void{
        $t=$this->ticket();$dir=$this->dir($t['id']);$d=json_decode(Crypt::decryptString(file_get_contents($dir.'/origen.enc')),true);$d['creado']=time()-1801;file_put_contents($dir.'/origen.enc',Crypt::encryptString(json_encode($d)));$this->getJson($t['estado_url'])->assertGone();
        touch($dir.'/demanda',time()-301);File::put(config('tiktok.directorio').'/historial.json','preservado');app(TikTokRetransmision::class)->tick();$this->assertDirectoryDoesNotExist($dir);$this->assertSame('preservado',File::get(config('tiktok.directorio').'/historial.json'));
    }
    public function test_reinicio_del_servicio_no_deja_un_video_antiguo_como_conectado():void{
        $t=$this->ticket();$dir=$this->dir($t['id']);touch($dir.'/demanda');file_put_contents($dir.'/estado.json',json_encode(['estado'=>'reproduciendo']));
        app(TikTokRetransmision::class)->tick();$this->getJson($t['estado_url'])->assertOk()->assertJsonPath('codigo','adaptador_reiniciado');
    }
    public function test_python_que_falla_muestra_incidencia_sin_reinicios_infinitos():void{
        $t=app(TikTokRetransmision::class)->registrar('https://edge.tiktokcdn.com/live.flv?sign=SECRETO',$this->admin->id);config(['tiktok.python'=>'/usr/bin/false']);$v=app(TikTokRetransmision::class);$v->tick();usleep(100000);$v->tick();
        $this->getJson($t['estado_url'])->assertOk()->assertJsonPath('estado','error')->assertJsonPath('codigo','adaptador_interrumpido');$v->detener();
    }
}
