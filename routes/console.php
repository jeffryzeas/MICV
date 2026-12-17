<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Limpieza diaria (auditoría de más de 12 meses, códigos vencidos, registros sin verificar).
// En el VPS agregue al cron:  * * * * * cd /var/www/mi-cv && php artisan schedule:run >> /dev/null 2>&1
Artisan::command('micv:limpiar', function () {
    $r = \App\Support\Limpieza::ejecutar();
    $this->info('Borrados → auditoría: ' . $r['auditoria'] . ' · códigos: ' . $r['codigos'] . ' · registros sin verificar: ' . $r['pendientes'] . ' · autoservicio: ' . $r['autoservicio']);
})->purpose('Borra datos vencidos según la política de privacidad');

\Illuminate\Support\Facades\Schedule::command('micv:limpiar')->dailyAt('03:15');

// Herramientas PDF: los archivos subidos y resultados se borran solos a las pocas horas.
Artisan::command('pdf:limpiar {--horas=}', function () {
    $horas = $this->option('horas');
    $n = app(\App\Services\MotorPdf::class)->limpiar($horas !== null ? (int) $horas : null);
    $this->info("Trabajos PDF borrados: {$n}");
})->purpose('Borra los archivos temporales de las herramientas PDF');
\Illuminate\Support\Facades\Schedule::command('pdf:limpiar')->everyThirtyMinutes();

Artisan::command('micv:video-promocional {--salida=Mi-CV-Tutorial.mp4}', function () {
    $salida = (string) $this->option('salida');
    if (!str_ends_with(strtolower($salida), '.mp4')) {
        $this->error('La salida debe terminar en .mp4.');
        return 1;
    }
    $salida = str_starts_with($salida, DIRECTORY_SEPARATOR) ? $salida : base_path($salida);
    if (file_exists($salida)) {
        $this->error('El archivo ya existe. Elija otro nombre.');
        return 1;
    }
    $carpeta = dirname($salida).'/.micv-video-'.\Illuminate\Support\Str::uuid();
    \Illuminate\Support\Facades\File::ensureDirectoryExists($carpeta, 0700);
    try {
        app(\App\Services\VideoPromocional::class)->generar($carpeta.'/video.mp4');
        if (!\Illuminate\Support\Facades\File::move($carpeta.'/video.mp4', $salida)) {
            $this->error('No se pudo guardar el archivo.');
            return 1;
        }
        $this->info($salida);
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($carpeta);
    }
    return 0;
})->purpose('Genera el tutorial de Mi CV con la interfaz actual y una cuenta ficticia');

\Illuminate\Support\Facades\Schedule::call(fn () => app(\App\Services\VideosPromocionales::class)->limpiar())
    ->name('videos-promocionales-limpiar')->dailyAt('03:30');

\Illuminate\Support\Facades\Schedule::command('micv:cv-limpiar-temporales')->everyMinute()->withoutOverlapping();

// Driver: vacía la papelera (más de 30 días) y borra subidas abandonadas.
Artisan::command('driver:limpiar', function () {
    $r = app(\App\Services\Driver\Almacen::class)->limpiar();
    $this->info("Papelera: {$r['papelera']} · subidas abandonadas: {$r['subidas']}");
})->purpose('Limpieza diaria del Driver');
\Illuminate\Support\Facades\Schedule::command('driver:limpiar')->dailyAt('03:40');

// Chat: borra los mensajes temporales vencidos, los «ver una vez» ya abiertos y los envíos que quedaron a medias.
Artisan::command('chat:limpiar', function () {
    $r = \App\Services\ChatLimpieza::ejecutar();
    $this->info('Temporales: '.$r['temporales'].' · ver una vez: '.$r['una_vez'].' · envíos a medias: '.$r['subidas']);
})->purpose('Limpieza del chat (temporales, ver una vez, subidas incompletas)');
\Illuminate\Support\Facades\Schedule::command('chat:limpiar')->everyMinute()->withoutOverlapping();

// WhatsApp: mensajes programados (cada minuto).
Artisan::command('whatsapp:programados', function () {
    $n = app(\App\Services\WhatsApp\Mensajeria::class)->enviarProgramados();
    if ($n) {
        $this->info("WhatsApp: {$n} mensaje(s) programado(s) enviados.");
    }
})->purpose('Envía los mensajes de WhatsApp programados que ya tocan');
\Illuminate\Support\Facades\Schedule::command('whatsapp:programados')->everyMinute()->withoutOverlapping(10);

// WhatsApp: las plantillas «En revisión» se actualizan solas (Meta las aprueba en minutos).
Artisan::command('whatsapp:plantillas', function () {
    $c = \App\Models\WhatsApp\Cuenta::actual();
    if (!$c->conectada() || !\App\Models\WhatsApp\Plantilla::whereIn('estado', ['PENDING', 'IN_APPEAL'])->exists()) {
        return;
    }
    try {
        $n = app(\App\Services\WhatsApp\Plantillas::class)->sincronizar();
        $this->info("WhatsApp: {$n} plantilla(s) al día.");
    } catch (\RuntimeException $e) {
        $this->warn($e->getMessage());
    }
})->purpose('Trae de Meta el estado de las plantillas en revisión');
\Illuminate\Support\Facades\Schedule::command('whatsapp:plantillas')->everyFiveMinutes()->withoutOverlapping(10);

// WhatsApp: revisa por qué una función (registro, entrar con código, avisos de CV) está o no disponible.
Artisan::command('whatsapp:estado', function () {
    $c = \App\Models\WhatsApp\Cuenta::actual();
    $p = fn (string $cual) => \App\Models\WhatsApp\Plantilla::where('nombre', \App\Models\WhatsApp\Plantilla::SISTEMA[$cual])->first();
    $ok = fn (bool $b) => $b ? 'SÍ' : 'NO';
    $codigo = $p('codigo');
    $aviso = $p('aviso');
    $this->line('WhatsApp vinculado ......................... '.$ok($c->conectada()).($c->numero ? ' ('.$c->numero.')' : ''));
    $this->line('Plantilla «Código de acceso» ............... '.($codigo ? $codigo->estado : 'NO CREADA'));
    $this->line('Plantilla «Documento listo» ................ '.($aviso ? $aviso->estado : 'NO CREADA'));
    $this->newLine();
    $this->line('Registro: opción WhatsApp .................. '.$ok(\App\Services\WhatsApp\Acceso::puedeEnviarCodigos()));
    $this->line('CV/tarjeta con «¿Desea recibirlo?» ......... '.$ok((bool) \App\Models\WhatsApp\Plantilla::delSistema('aviso')));
    if (!$codigo || !$aviso) {
        $this->warn('Cree las que faltan en WhatsApp → Plantillas → Plantillas del sistema.');
    } elseif ($codigo->estado !== 'APPROVED' || $aviso->estado !== 'APPROVED') {
        $this->warn('Alguna sigue en revisión o fue rechazada: toque «Traer de Meta» en Plantillas (o ejecute php artisan whatsapp:plantillas).');
    }
})->purpose('Muestra qué funciones de WhatsApp están activas y por qué');

// Videos ya subidos: los largos se parten en pedacitos (HLS) para verlos sin cortes.
Artisan::command('video:pedacitos', function () {
    $chat = 0;
    \App\Models\JzMensaje::where('tipo', 'video')->whereNotNull('archivo')->whereNull('eliminado_en')->where('una_vez', false)->orderBy('id')
        ->chunkById(200, function ($ms) use (&$chat) {
            foreach ($ms as $m) {
                $meta = $m->meta ?? [];
                if (!empty($meta['hls']) || !empty($meta['procesando']) || (float) ($meta['duracion'] ?? 0) < \App\Services\VideoHls::DESDE) {
                    continue;
                }
                $m->update(['meta' => $meta + ['hls_pendiente' => true]]);
                \App\Services\ChatAdjunto::despacharConversion($m->id);
                $chat++;
            }
        });
    $driver = 0;
    \App\Models\Driver\Item::where('clase', 'video')->where('vista_estado', 'lista')->whereNull('eliminado_en')->orderBy('id')
        ->chunkById(200, function ($items) use (&$driver) {
            foreach ($items as $i) {
                if ($i->meta('hls') || (float) $i->meta('duracion') < \App\Services\VideoHls::DESDE) {
                    continue;
                }
                \App\Jobs\ProcesarVistaDriver::dispatch($i->id);
                $driver++;
            }
        });
    $this->info("En cola: {$chat} video(s) del chat y {$driver} del Driver. Se procesan en el trabajador micv-driver.");
})->purpose('Parte en pedacitos (HLS) los videos largos que ya estaban subidos');
