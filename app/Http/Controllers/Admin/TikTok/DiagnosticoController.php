<?php
namespace App\Http\Controllers\Admin\TikTok;

use App\Http\Controllers\Controller;
use App\Models\TikTokCuenta;
use App\Services\{TikTokDiagnostico,TikTokFuentes,TikTokConsulta};
use Illuminate\Http\Request;

class DiagnosticoController extends Controller
{
    private function admin(Request $r):void{abort_unless($r->user()?->esAdmin()&&$r->user()->activo,403);}
    public function index(Request $r,TikTokCuenta $cuenta){
        $this->admin($r);$usuarios=array_values(array_unique([$cuenta->usuario,...$cuenta->salasPublicas()]));$fuentes=TikTokFuentes::filas($cuenta);$salud=app(TikTokConsulta::class)->salud();
        if(!in_array($cuenta->usuario,array_column($fuentes,'usuario'),true))array_unshift($fuentes,['usuario'=>$cuenta->usuario,'etiqueta'=>$cuenta->etiquetaEstado(),'detalle'=>$fuentes?'El perfil principal se comprobará en el próximo ciclo del capturador.':$cuenta->detalle]);
        return response()->view('admin.tiktok.diagnostico',compact('cuenta','usuarios','fuentes','salud'))->header('Cache-Control','private, no-store');
    }
    public function ejecutar(Request $r,TikTokCuenta $cuenta,TikTokDiagnostico $diagnostico){
        $this->admin($r);$r->validate(['usuario'=>'required|string|regex:/^[a-z0-9_.]{2,24}$/D']);$usuario=$r->input('usuario');
        abort_unless(in_array($usuario,[$cuenta->usuario,...$cuenta->salasPublicas()],true),422);
        $admin=$r->user()->id;
        return response()->stream(function()use($diagnostico,$usuario,$admin){
            try{foreach($diagnostico->eventos($usuario)as$e){echo json_encode($e,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),"\n";if(ob_get_level()>0)@ob_flush();flush();}}
            catch(\Throwable){echo json_encode(['v'=>1,'tipo'=>'fallo','mensaje'=>'No se pudo completar el diagnóstico. Revise Python, las dependencias y el registro del servidor.']),"\n";}
            $fuentes=[];foreach($diagnostico->fuentesVideo()as$f){try{$fuentes[]=app(\App\Services\TikTokRetransmision::class)->registrar($f['url'],$admin,false)+['calidad'=>$f['calidad']??'principal'];}catch(\Throwable){}}
            if($fuentes)echo json_encode(['v'=>1,'tipo'=>'videos_detectados','fuentes'=>$fuentes],JSON_THROW_ON_ERROR),"\n";
        },200,['Content-Type'=>'application/x-ndjson; charset=UTF-8','Cache-Control'=>'private, no-store','X-Accel-Buffering'=>'no','X-Content-Type-Options'=>'nosniff']);
    }
}
