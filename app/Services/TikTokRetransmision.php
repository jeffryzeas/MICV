<?php
namespace App\Services;
use Illuminate\Support\Facades\{Crypt,File};
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class TikTokRetransmision
{
    private array $procesos=[];
    private function raiz():string{return config('tiktok.directorio').'/visor-flv';}
    private function carpeta(string $id):string{abort_unless(Str::isUuid($id),404);return $this->raiz().'/'.$id;}
    public function registrar(string $url,int $usuario,bool $activar=true):array{
        abort_unless(app(TikTokVideo::class)->urlValida($url)&&str_ends_with(strtolower(parse_url($url,PHP_URL_PATH)??''),'.flv'),422,'Use un enlace HTTPS FLV de TikTok CDN.');
        $id=(string)Str::uuid();$dir=$this->carpeta($id);File::ensureDirectoryExists($dir,0700);File::put($dir.'/origen.enc',Crypt::encryptString(json_encode(['url'=>$url,'usuario'=>$usuario,'creado'=>time()],JSON_THROW_ON_ERROR)));chmod($dir.'/origen.enc',0600);
        if($activar)touch($dir.'/demanda');
        return $this->urls($id);
    }
    private function descriptor(string $id):array{
        $path=$this->carpeta($id).'/origen.enc';abort_unless(is_file($path),410);
        try{$d=json_decode(Crypt::decryptString(file_get_contents($path)),true,flags:JSON_THROW_ON_ERROR);}catch(\Throwable){abort(410);}
        abort_unless(($d['creado']??0)>time()-1800,410);return $d;
    }
    public function autorizado(string $id,int $usuario):array{
        $d=$this->descriptor($id);abort_unless(($d['usuario']??null)===$usuario,404);
        if(isset($d['live_id'])){$live=\App\Models\TikTokLive::find($d['live_id']);abort_unless($live&&$live->cuenta_id===($d['cuenta_id']??null)&&app(TikTokVideo::class)->activo($live->cuenta,$live),410);}
        return $d;
    }
    public function paraLive(\App\Models\TikTokLive $live,string $url,int $usuario):array{
        File::ensureDirectoryExists($this->raiz(),0700);$lock=fopen($this->raiz().'/.preparar.lock','c');if(!$lock)abort(503);chmod($this->raiz().'/.preparar.lock',0600);
        try{if(!flock($lock,LOCK_EX))abort(503);return $this->buscarPreparacion($live,$url,$usuario);}finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    private function buscarPreparacion(\App\Models\TikTokLive $live,string $url,int $usuario):array{
        $raiz=$this->raiz();File::ensureDirectoryExists($raiz,0700);
        // Reutiliza la preparación del mismo administrador y de la misma sala.
        foreach(File::directories($raiz)as$dir){$id=basename($dir);if(!Str::isUuid($id)||!is_file($dir.'/demanda')||filemtime($dir.'/demanda')<time()-45||is_file($dir.'/detener'))continue;
            try{$d=$this->descriptor($id);}catch(\Throwable){continue;}
            $estado=is_file($dir.'/estado.json')?json_decode(file_get_contents($dir.'/estado.json'),true):[];
            if(($d['usuario']??null)===$usuario&&($d['live_id']??null)===$live->id&&($d['url']??null)===$url&&!in_array($estado['estado']??null,['error','finalizado'],true)){touch($dir.'/demanda');return $this->urls($id);}
        }
        $t=$this->registrar($url,$usuario);$path=$this->carpeta($t['id']).'/origen.enc';$d=$this->descriptor($t['id']);$d['live_id']=$live->id;$d['cuenta_id']=$live->cuenta_id;File::put($path,Crypt::encryptString(json_encode($d,JSON_THROW_ON_ERROR)));chmod($path,0600);return $t;
    }
    public function urls(string $id):array{return ['id'=>$id,'estado_url'=>route('admin.tiktok.flv.estado',$id),'manifest_url'=>route('admin.tiktok.flv.manifiesto',$id),'detener_url'=>route('admin.tiktok.flv.detener',$id)];}
    public function detenerTicket(string $id,int $usuario):void{$this->autorizado($id,$usuario);touch($this->carpeta($id).'/detener');}
    public function estado(string $id,int $usuario):array{
        $this->autorizado($id,$usuario);$dir=$this->carpeta($id);touch($dir.'/demanda');$d=is_file($dir.'/estado.json')?json_decode(file_get_contents($dir.'/estado.json'),true):null;
        $listo=is_file($dir.'/index.m3u8')&&filesize($dir.'/index.m3u8')>20;
        return ($d??['estado'=>'en_cola','mensaje'=>'Esperando al adaptador del servicio micv-tiktok o un cupo de video.'])+['disponible'=>$listo]+$this->urls($id);
    }
    public function manifiesto(string $id,int $usuario):string{
        $this->autorizado($id,$usuario);$dir=$this->carpeta($id);touch($dir.'/demanda');abort_unless(is_file($dir.'/index.m3u8'),409);
        $texto=file_get_contents($dir.'/index.m3u8');abort_unless(strlen($texto)<65536&&str_starts_with($texto,'#EXTM3U'),502);
        return preg_replace_callback('/^seg-\d{6}\.ts$/m',fn($m)=>route('admin.tiktok.flv.segmento',[$id,$m[0]]),$texto);
    }
    public function segmento(string $id,string $archivo,int $usuario):string{$this->autorizado($id,$usuario);abort_unless(preg_match('/^seg-\d{6}\.ts$/D',$archivo),404);$p=$this->carpeta($id).'/'.$archivo;abort_unless(is_file($p),404);return $p;}
    public function tick():void{
        $raiz=$this->raiz();if(!is_dir($raiz))return;
        foreach($this->procesos as$id=>$p){$dir=$this->carpeta($id);clearstatcache(true,$dir.'/demanda');$demanda=is_file($dir.'/demanda')?filemtime($dir.'/demanda'):0;if(!$p->isRunning()||$demanda<time()-45||is_file($dir.'/detener')){if($p->isRunning())$p->stop(2);if($demanda<time()-45||is_file($dir.'/detener'))File::put($dir.'/estado.json',json_encode(['estado'=>'error','codigo'=>'vista_detenida','mensaje'=>'La vista se detuvo o quedó inactiva. Prepare el enlace otra vez.']));if(!is_file($dir.'/estado.json'))File::put($dir.'/estado.json',json_encode(['estado'=>'error','codigo'=>'adaptador_interrumpido','mensaje'=>'Python terminó sin producir un estado. Revise sus dependencias y FFmpeg.']));unset($this->procesos[$id]);}}
        foreach(File::directories($raiz)as$dir){$id=basename($dir);if(!Str::isUuid($id))continue;clearstatcache(true,$dir.'/demanda');$demanda=is_file($dir.'/demanda')?filemtime($dir.'/demanda'):0;
            if(($demanda?:filemtime($dir))<time()-300&&!isset($this->procesos[$id])){File::deleteDirectory($dir);continue;}
            if(!isset($this->procesos[$id])&&is_file($dir.'/estado.json')){
                $previo=json_decode(file_get_contents($dir.'/estado.json'),true);
                if(in_array($previo['estado']??null,['preparando','reproduciendo'],true))File::put($dir.'/estado.json',json_encode(['estado'=>'error','codigo'=>'adaptador_reiniciado','mensaje'=>'El adaptador se reinició. Prepare el enlace vigente otra vez.']));
            }
            if(!$demanda||$demanda<time()-45||is_file($dir.'/detener')||isset($this->procesos[$id])||is_file($dir.'/estado.json')||count($this->procesos)>=config('tiktok.videos_simultaneos',1))continue;
            try{$d=$this->descriptor($id);$p=new Process([config('tiktok.python'),'-u',resource_path('tiktok/traer_video.py')],base_path());$p->setInput(json_encode(['url'=>$d['url'],'carpeta'=>$dir,'ffmpeg'=>config('micv.video.ffmpeg','ffmpeg')],JSON_THROW_ON_ERROR));$p->setTimeout(null);$p->disableOutput();$p->start();$this->procesos[$id]=$p;}catch(\Throwable){File::put($dir.'/estado.json',json_encode(['estado'=>'error','mensaje'=>'No se pudo iniciar Python o FFmpeg.']));}
        }
    }
    public function detener():void{foreach($this->procesos as$p)if($p->isRunning())$p->stop(2);$this->procesos=[];}
}
