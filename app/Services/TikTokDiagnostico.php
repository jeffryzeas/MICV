<?php
namespace App\Services;

use Symfony\Component\Process\Process;

class TikTokDiagnostico
{
    private array $fuentes=[];
    public function fuentesVideo():array{return $this->fuentes;}
    public function eventos(string $usuario):\Generator
    {
        $this->fuentes=[];
        if(!preg_match('/^[a-z0-9_.]{2,24}$/D',$usuario))throw new \InvalidArgumentException('Usuario inválido.');
        if(!is_executable(config('tiktok.python')))throw new \RuntimeException('No se encontró el Python configurado para TikTok.');
        $p=new Process([config('tiktok.python'),'-u',resource_path('tiktok/diagnosticar.py'),$usuario,'--incluir-video-interno'],base_path(),['PYTHONDONTWRITEBYTECODE'=>'1']);
        $p->setTimeout(45);$buffer='';$total=0;$errores='';
        try{
            $p->start();
            do{
                $corriendo=$p->isRunning();$bytes=$p->getIncrementalOutput();$p->clearOutput();$errores=substr($errores.$p->getIncrementalErrorOutput(),-8192);$p->clearErrorOutput();$total+=strlen($bytes);$buffer.=$bytes;
                if($total>262144)throw new \RuntimeException('La comprobación excedió el tamaño de respuesta permitido.');
                while(($pos=strpos($buffer,"\n"))!==false){$linea=substr($buffer,0,$pos);$buffer=substr($buffer,$pos+1);$d=json_decode($linea,true);if(is_array($d)&&($d['v']??null)===1){if(($d['tipo']??null)==='fuentes_video_internas'){$this->fuentes=array_slice(array_merge($this->fuentes,$d['fuentes']??[]),0,4);continue;}yield $d;}}
                $p->checkTimeout();if(connection_aborted()||!$corriendo)break;usleep(100000);
            }while(true);
            if(!$p->isSuccessful()){
                $error=[];if(preg_match('/^(ModuleNotFoundError|ImportError|SyntaxError|TypeError|ValueError|RuntimeError):/m',$errores,$m))$error['clase']=$m[1];
                if(preg_match('/No module named \'([a-zA-Z0-9_.]+)\'/',$errores,$m))$error['modulo']=$m[1];
                yield ['v'=>1,'tipo'=>'fallo','mensaje'=>'El proceso de diagnóstico terminó sin completar. Revise Python y sus dependencias.','error'=>$error];
            }
        }finally{if($p->isRunning())$p->stop(1);}
    }
}
