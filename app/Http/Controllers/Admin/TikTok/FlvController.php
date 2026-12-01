<?php
namespace App\Http\Controllers\Admin\TikTok;
use App\Http\Controllers\Controller;
use App\Services\TikTokRetransmision;
use Illuminate\Http\Request;
class FlvController extends Controller
{
    private function usuario(Request $r):int{abort_unless($r->user()?->esAdmin()&&$r->user()->activo,403);return $r->user()->id;}
    public function crear(Request $r,TikTokRetransmision $v){$id=$this->usuario($r);$d=$r->validate(['video_url'=>'required|string|max:2048']);return response()->json($v->registrar($d['video_url'],$id))->header('Cache-Control','private, no-store');}
    public function activar(Request $r,string $id,TikTokRetransmision $v){return response()->json($v->activar($id,$this->usuario($r)))->header('Cache-Control','private, no-store');}
    public function detener(Request $r,string $id,TikTokRetransmision $v){$v->detenerTicket($id,$this->usuario($r));return response()->json(['ok'=>true]);}
    public function estado(Request $r,string $id,TikTokRetransmision $v){return response()->json($v->estado($id,$this->usuario($r)))->header('Cache-Control','private, no-store');}
    public function manifiesto(Request $r,string $id,TikTokRetransmision $v){return response($v->manifiesto($id,$this->usuario($r)),200,['Content-Type'=>'application/vnd.apple.mpegurl','Cache-Control'=>'private, no-store']);}
    public function segmento(Request $r,string $id,string $archivo,TikTokRetransmision $v){return response()->file($v->segmento($id,$archivo,$this->usuario($r)),['Content-Type'=>'video/mp2t','Cache-Control'=>'private, no-store']);}
}
