<?php
// Documentos de prueba generados desde las vistas reales y una BD SQLite efímera.
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','database.connections.sqlite.url'=>null,'cache.default'=>'array','session.driver'=>'array','app.url'=>'http://pos.test','app.key'=>'base64:'.base64_encode(str_repeat('x',32))]);
Illuminate\Support\Facades\DB::purge('sqlite');Illuminate\Support\Facades\Artisan::call('migrate',['--force'=>true]);
Illuminate\Support\Facades\URL::forceRootUrl('http://pos.test');Illuminate\Support\Facades\URL::forceScheme('http');app('session')->driver()->start();
Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
$cy=App\Models\Cyber::create(['codigo'=>'DEMO','nombre'=>'Comercial El Progreso']);
$u=App\Models\User::create(['usuario'=>'PRUEBA','name'=>'María López','email'=>'prueba@example.test','password'=>'prueba-segura','rol'=>'admin','cyber_id'=>$cy->id,'activo'=>true]);auth()->login($u);session(['pos_cyber'=>$cy->id]);
$request=Illuminate\Http\Request::create('http://pos.test/pos/reportes');$request->setLaravelSession(app('session')->driver());$request->setUserResolver(fn()=>$u);app()->instance('request',$request);
$cfg=App\Models\Pos\PosConfig::para($cy);$cfg->update(['nombre_comercial'=>'Comercial El Progreso','razon_social'=>'Comercial El Progreso S.A.','id_fiscal'=>'J0000000000001','direccion'=>'Del parque central 200 metros al norte, Managua','telefono'=>'+505 2222 0000','correo'=>'ventas@example.test','impuesto_tasa'=>15,'precios_con_impuesto'=>true]);
$caja=App\Models\Pos\PosCaja::create(['cyber_id'=>$cy->id,'user_id'=>$u->id,'abierta_en'=>now(),'monto_inicial'=>100]);
$p=App\Models\Pos\PosProducto::create(['cyber_id'=>$cy->id,'nombre'=>'Cuaderno universitario de espiral, 100 hojas, rayado, presentación especial','codigo'=>'ART-001','precio'=>115,'costo'=>40,'stock'=>1000,'stock_minimo'=>20,'controla_stock'=>true,'activo'=>true,'unidad'=>'ud']);
$d=['clave_operacion'=>'11111111-1111-4111-8111-111111111111','cliente_nombre'=>'Ana María Ramírez Rodríguez','items'=>[['producto_id'=>$p->id,'cantidad'=>2,'precio'=>115]],'descuento_pct'=>10,'pagos'=>[['metodo'=>'efectivo','monto'=>250]]];
$v=App\Services\Pos\Ventas::registrar($d,$cfg,$caja,$u);$com=new App\Services\Pos\Comprobantes;
$out=[];foreach([80,58] as$ancho){$cfg->update(['ancho_tiquete'=>$ancho]);$out['voucher'.$ancho]=$com->html($v,$cfg,'pdf');}
$out['a4']=$com->html($v,$cfg,'pdf','a4');
$d['clave_operacion']='22222222-2222-4222-8222-222222222222';$d['items']=array_fill(0,85,['producto_id'=>$p->id,'cantidad'=>1,'precio'=>115]);$d['pagos']=[['metodo'=>'efectivo','monto'=>10000]];
$largo=App\Services\Pos\Ventas::registrar($d,$cfg,$caja,$u);$largo->load('items');foreach($largo->items as$i=>$it)$it->update(['descripcion'=>'LÍNEA '.str_pad($i+1,3,'0',STR_PAD_LEFT).' — '.$p->nombre]);$largo->unsetRelation('items');
$out['a4-largo']=$com->html($largo,$cfg,'pdf','a4');$out['voucher58-largo']=$com->html($largo,$cfg,'pdf');
$datos=(new App\Http\Controllers\Pos\ReporteController)->index($request)->getData();$datos+=['papel'=>'A4','orientacion'=>'portrait','logo'=>null];$out['ventas']=view('exports.ventas',$datos)->render();
$out['caja']=view('exports.pos-caja',['cfg'=>$cfg,'cyberPos'=>$cy,'caja'=>$caja->load('usuario','cerro'),'r'=>$caja->resumen(),'movs'=>collect(),'logo'=>null,'papel'=>'A4','orientacion'=>'portrait'])->render();
$out['inventario']=view('exports.pos-inventario',['cfg'=>$cfg,'cyberPos'=>$cy,'productos'=>collect([$p->fresh()]),'bajos'=>false,'valorCosto'=>36520,'valorVenta'=>104995,'logo'=>null,'papel'=>'A4','orientacion'=>'landscape'])->render();
$out['detalle']=view('pos.venta',['cfg'=>$cfg,'cyberPos'=>$cy,'cybersPos'=>collect([$cy]),'v'=>$v->load('items','pagos','usuario','cliente','anulo','caja')])->render();
echo json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
