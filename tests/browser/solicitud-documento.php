<?php
// Render de la vista pública real; utiliza únicamente una base efímera en memoria.
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','database.connections.sqlite.url'=>null,'cache.default'=>'array','session.driver'=>'array','app.url'=>'http://solicitud.test','app.key'=>'base64:'.base64_encode(str_repeat('x',32))]);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\Artisan::call('migrate',['--force'=>true]);
Illuminate\Support\Facades\URL::forceRootUrl('http://solicitud.test');
Illuminate\Support\Facades\URL::forceScheme('http');
app('session')->driver()->start();app('request')->setLaravelSession(app('session')->driver());
Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
if(($argv[1]??'')==='pasaporte')Illuminate\Support\Facades\Session::flashInput(['pais'=>'NI','tipo_documento'=>'pasaporte','numero_documento'=>'A1234567','fecha_nacimiento'=>'1998-05-15','municipio_nacimiento'=>'Matagalpa','departamento_nacimiento'=>'Matagalpa']);
$s=new App\Models\CvSolicitud(['vence_en'=>now()->addHour()]);$s->setRelation('cyber',null);
echo view('solicitudes-cv.formulario',['s'=>$s,'token'=>str_repeat('x',64),'clienteNuevo'=>new App\Models\Cliente,'cybers'=>collect()])->render();
