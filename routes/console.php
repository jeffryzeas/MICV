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
// Colas: los trabajos fallidos de más de 30 días se borran solos (la tabla no crece sin fin).
\Illuminate\Support\Facades\Schedule::command('queue:prune-failed --hours=720')->dailyAt('03:20');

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

// Videos ya subidos: se parten en pedacitos (HLS) en varias calidades. --todos rehace también los de una sola calidad.
Artisan::command('video:pedacitos {--todos : Rehacer también los que ya estaban partidos en una sola calidad}', function () {
    $rehacer = (bool) $this->option('todos');
    $chat = 0;
    \App\Models\JzMensaje::where('tipo', 'video')->whereNotNull('archivo')->whereNull('eliminado_en')->where('una_vez', false)->orderBy('id')
        ->chunkById(200, function ($ms) use (&$chat, $rehacer) {
            foreach ($ms as $m) {
                $meta = $m->meta ?? [];
                $listo = !empty($meta['hls']['var']) || (!$rehacer && !empty($meta['hls']));
                if ($listo || !empty($meta['procesando']) || (float) ($meta['duracion'] ?? 0) < \App\Services\VideoHls::DESDE) {
                    continue;
                }
                $m->update(['meta' => array_merge($meta, ['hls_pendiente' => true])]);
                \App\Services\ChatAdjunto::despacharConversion($m->id);
                $chat++;
            }
        });
    $driver = 0;
    \App\Models\Driver\Item::where('clase', 'video')->where('vista_estado', 'lista')->whereNull('eliminado_en')->orderBy('id')
        ->chunkById(200, function ($items) use (&$driver, $rehacer) {
            foreach ($items as $i) {
                $listo = $i->meta('calidades') || (!$rehacer && $i->meta('hls'));
                if ($listo || (float) $i->meta('duracion') < \App\Services\VideoHls::DESDE) {
                    continue;
                }
                \App\Jobs\ProcesarVistaDriver::dispatch($i->id);
                $driver++;
            }
        });
    $sync = config('queue.connections.driver.driver') === 'sync';
    $this->info("Listos para partir: {$chat} video(s) del chat y {$driver} del Driver.".($sync ? ' (Se procesaron aquí mismo.)' : ' Los procesa el trabajador micv-driver.'));
})->purpose('Parte en pedacitos (HLS, varias calidades) los videos que ya estaban subidos');

// Diagnóstico: ¿por qué un video no se ve por pedacitos?
Artisan::command('video:estado', function () {
    $ok = fn (bool $b) => $b ? 'SÍ' : 'NO';
    $ff = (string) config('driver.ffmpeg');
    $fp = (string) config('driver.ffprobe');
    $cola = (string) config('queue.connections.driver.driver');
    $this->line('ffmpeg ('.$ff.') ....................... '.$ok(is_executable($ff)));
    $this->line('ffprobe ('.$fp.') ..................... '.$ok(is_executable($fp)));
    $py = (new \Symfony\Component\Process\ExecutableFinder)->find('python3');
    $this->line('python3 (repara videos dañados) ............... '.$ok((bool) $py));
    $trabajador = null;
    if ($cola === 'sync') {
        $this->line('Cola de videos ................................ sync (se procesan al subir, sin trabajador)');
    } else {
        $p = new \Symfony\Component\Process\Process(['pgrep', '-f', 'queue:work driver']);
        $p->run();
        $trabajador = trim($p->getOutput()) !== '';
        $pend = \Illuminate\Support\Facades\Schema::hasTable('jobs') ? \Illuminate\Support\Facades\DB::table('jobs')->where('queue', 'driver')->count() : 0;
        $fall = \Illuminate\Support\Facades\Schema::hasTable('failed_jobs') ? \Illuminate\Support\Facades\DB::table('failed_jobs')->where('queue', 'driver')->where('failed_at', '>=', now()->subDays(7))->count() : 0;
        $this->line('Trabajador micv-driver funcionando ............ '.$ok($trabajador));
        $this->line('Trabajos de video en espera ................... '.$pend);
        $this->line('Trabajos de video fallidos (7 días) ........... '.$fall);
    }
    $this->newLine();
    $desde = \App\Services\VideoHls::DESDE;
    $chat = \App\Models\JzMensaje::where('tipo', 'video')->whereNotNull('archivo')->whereNull('eliminado_en')->get(['id', 'meta'])
        ->filter(fn ($m) => (float) ($m->meta['duracion'] ?? 0) >= $desde);
    $this->line("Chat · videos de {$desde} s o más ............... ".$chat->count());
    $this->line('   por pedacitos con varias calidades ........ '.$chat->filter(fn ($m) => !empty($m->meta['hls']['var']))->count());
    $this->line('   preparándose ............................... '.$chat->filter(fn ($m) => !empty($m->meta['hls_pendiente']) || !empty($m->meta['procesando']))->count());
    $this->line('   sin partir ................................. '.$chat->filter(fn ($m) => empty($m->meta['hls']) && empty($m->meta['hls_pendiente']))->count());
    $drv = \App\Models\Driver\Item::where('clase', 'video')->whereNull('eliminado_en')->get()->filter(fn ($i) => (float) $i->meta('duracion') >= $desde);
    $this->line("Driver · videos de {$desde} s o más ............. ".$drv->count());
    $this->line('   por pedacitos con varias calidades ........ '.$drv->filter(fn ($i) => (bool) $i->meta('calidades'))->count());
    $this->line('   preparándose ............................... '.$drv->filter(fn ($i) => in_array($i->vista_estado, ['pendiente', 'procesando'], true))->count());
    $this->newLine();
    if (!is_executable($ff) || !is_executable($fp)) {
        $this->warn('Falta ffmpeg: sudo apt install ffmpeg');
    } elseif ($trabajador === false) {
        $this->warn('El trabajador no está corriendo: sudo systemctl restart micv-driver (o instálelo con sudo bash bin/instalar-driver.sh).');
    } elseif ($chat->filter(fn ($m) => empty($m->meta['hls']['var']))->count() || $drv->filter(fn ($i) => !$i->meta('calidades'))->count()) {
        $this->warn('Hay videos sin las calidades nuevas: sudo -u www-data php artisan video:pedacitos --todos');
    } else {
        $this->info('Todo listo: los videos se ven por pedacitos y cambian de calidad según el internet.');
    }
})->purpose('Muestra si los videos se están partiendo en pedacitos y qué falta');

// Diagnóstico de un video que no se reproduce: qué trae adentro y dónde está dañado.
Artisan::command('video:revisar {video : id del Driver (lo que va después de ?f= en la dirección) o ruta del archivo}', function () {
    $arg = (string) $this->argument('video');
    $ruta = is_file($arg) ? $arg : null;
    if (!$ruta && ($i = \App\Models\Driver\Item::where('uuid', $arg)->first()) && $i->version) {
        $ruta = app(\App\Services\Driver\Almacen::class)->absoluta($i->version->ruta);
        $this->line('Driver: '.$i->nombre.'  ·  vista: '.$i->vista_estado.'  ·  calidades: '.json_encode($i->meta('calidades')));
    }
    if (!$ruta || !is_file($ruta)) {
        $this->error('No encontré ese video.');

        return 1;
    }
    $ff = (string) config('driver.ffmpeg');
    $fp = (string) config('driver.ffprobe');
    $this->line('Archivo: '.$ruta.' ('.round(filesize($ruta) / 1048576, 1).' MB)');
    $p = new \Symfony\Component\Process\Process([$fp, '-v', 'error', '-show_entries',
        'format=format_name,duration,bit_rate:stream=index,codec_type,codec_name,codec_tag_string,profile,width,height,pix_fmt,avg_frame_rate,sample_rate,channels,duration,nb_frames',
        '-of', 'json', $ruta]);
    $p->run();
    $d = json_decode($p->getOutput(), true) ?: [];
    $this->line('Formato: '.($d['format']['format_name'] ?? '?').' · '.round((float) ($d['format']['duration'] ?? 0)).' s');
    foreach ($d['streams'] ?? [] as $s) {
        $this->line(sprintf('  #%d %s: %s (%s) %s %s', $s['index'], $s['codec_type'] ?? '?', $s['codec_name'] ?? '?', $s['profile'] ?? '-',
            isset($s['width']) ? $s['width'].'x'.$s['height'].' '.($s['pix_fmt'] ?? '').' '.($s['avg_frame_rate'] ?? '') : (($s['sample_rate'] ?? '').' Hz '.($s['channels'] ?? '').' canales'),
            isset($s['duration']) ? round((float) $s['duration']).' s' : ''));
    }
    if ($p->getErrorOutput()) {
        $this->warn('ffprobe: '.mb_substr(trim($p->getErrorOutput()), 0, 300));
    }
    foreach (['v' => 'video', 'a' => 'audio'] as $t => $nombre) {
        $q = new \Symfony\Component\Process\Process([$ff, '-hide_banner', '-v', 'error', '-nostdin', '-i', $ruta, '-map', "0:$t:0?", '-f', 'null', '-'], null, null, null, 1800);
        $q->run();
        $err = preg_split('/\R/', trim($q->getErrorOutput()), -1, PREG_SPLIT_NO_EMPTY);
        $tipos = collect($err)->map(fn ($l) => preg_replace('/^\[[^\]]+\]\s*|\(.*?\)|\d+/', '', $l))->countBy()->sortDesc()->take(4);
        $this->line("Decodificar el $nombre: ".(count($err) ? count($err).' errores' : 'sin errores').' (código '.$q->getExitCode().')');
        foreach ($tipos as $l => $n) {
            $this->line('    '.$n.' × '.trim($l));
        }
    }
    $this->newLine();
    $this->line('Copie todo esto y envíelo para revisar el video.');
})->purpose('Revisa un video que no se reproduce: qué trae y dónde está dañado');

// Reciclaje: reporte de la tarde al jefe (los mismos mensajes de «Mensajes / SMS»).
Artisan::command('reciclaje:avisos', function () {
    foreach (app(\App\Services\Reciclaje\Avisos::class)->automaticos() as $linea) {
        $this->line($linea);
    }
})->purpose('Envía por WhatsApp el reporte diario al jefe de cada recicladora');
\Illuminate\Support\Facades\Schedule::command('reciclaje:avisos')->everyFiveMinutes()->withoutOverlapping(15);

// Cumpleaños de las personas de los CV: felicitación automática por WhatsApp (si el administrador la activó).
Artisan::command('cumpleanos:felicitar', function () {
    foreach (app(\App\Services\Cumpleanos::class)->automaticos() as $linea) {
        $this->line($linea);
    }
})->purpose('Felicita por WhatsApp a las personas de los CV que cumplen años hoy');
\Illuminate\Support\Facades\Schedule::command('cumpleanos:felicitar')->everyFiveMinutes()->withoutOverlapping(30);
