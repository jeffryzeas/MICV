<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use App\Services\TikTokDiagnostico;
class TikTokDiagnosticoCommand extends Command
{
    protected $signature='micv:tiktok-diagnostico {usuario : Usuario público, con o sin @}';
    protected $description='Comprueba respuestas públicas sin guardar comentarios, abrir WebSockets ni modificar configuración';
    public function handle(TikTokDiagnostico $diagnostico):int{
        $usuario=strtolower(ltrim($this->argument('usuario'),'@'));
        if(!preg_match('/^[a-z0-9_.]{2,24}$/D',$usuario)){$this->error('Usuario inválido.');return 1;}
        try{$fallo=false;foreach($diagnostico->eventos($usuario)as$e){$fallo=$fallo||($e['tipo']??null)==='fallo';$this->line(json_encode($e,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));}return $fallo?1:0;}
        catch(\Throwable){$this->error('No se pudo completar el diagnóstico. Revise el Python configurado y sus dependencias.');return 1;}
    }
}
