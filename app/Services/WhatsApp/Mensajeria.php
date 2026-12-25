<?php

namespace App\Services\WhatsApp;

use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\User;
use App\Models\WhatsApp\Contacto;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Mensaje;
use App\Models\WhatsApp\Plantilla;
use App\Services\PostulacionPdf;
use App\Services\CvDatos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Envío de mensajes: texto, plantillas, archivos y el CV del cliente; ahora o programados. */
class Mensajeria
{
    public const VARIABLES = [
        'primer_nombre' => 'Primer nombre del cliente',
        'nombre_completo' => 'Nombre completo del cliente',
        'profesion' => 'Profesión del cliente',
        'correo' => 'Correo del cliente',
        'negocio' => 'Nombre del negocio',
        'saludo' => 'Buenos días / tardes / noches (según la hora)',
        'fecha' => 'Fecha de hoy',
        'libre' => 'Lo escribo al enviar',
    ];

    public const TIPOS_ARCHIVO = [
        'application/pdf' => 'document', 'image/jpeg' => 'image', 'image/png' => 'image', 'image/webp' => 'image',
        'application/msword' => 'document', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'document',
        'application/vnd.ms-excel' => 'document', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'document',
        'text/plain' => 'document', 'audio/mpeg' => 'audio', 'audio/ogg' => 'audio', 'audio/mp4' => 'audio', 'video/mp4' => 'video',
    ];

    public function __construct(private Api $api)
    {
    }

    // ───────────── Contactos

    /** «+505» y «8765 4321» → «50587654321». */
    public static function waId(?string $codigo, ?string $numero): ?string
    {
        $n = preg_replace('/\D/', '', (string) $numero);
        if ($n === '') {
            return null;
        }
        $c = preg_replace('/\D/', '', (string) $codigo);
        if (strlen($n) <= 8 && $c !== '') {
            $n = $c.$n; // número local: se le pone el código del país
        }

        return strlen($n) >= 8 && strlen($n) <= 15 ? $n : null;
    }

    public function contactoDeCliente(Cliente $c): Contacto
    {
        $wa = self::waId($c->telefono_codigo_pais ?: '+505', $c->telefono);
        if (!$wa) {
            throw new RuntimeException('El cliente no tiene un teléfono válido.');
        }
        $k = Contacto::firstOrCreate(['wa_id' => $wa]);
        if ($k->cliente_id !== $c->id) {
            $k->update(['cliente_id' => $c->id]);
        }

        return $k;
    }

    public function contactoDeNumero(string $numero, string $codigo = '+505'): Contacto
    {
        $wa = self::waId(str_starts_with(trim($numero), '+') ? '' : $codigo, $numero);
        if (!$wa) {
            throw new RuntimeException('Escriba un número válido con código de país.');
        }
        $k = Contacto::firstOrCreate(['wa_id' => $wa]);
        if (!$k->cliente_id && ($c = self::clientePorWaId($wa))) {
            $k->update(['cliente_id' => $c->id]);
        }

        return $k;
    }

    /** Busca al cliente dueño de un número de WhatsApp. */
    public static function clientePorWaId(string $wa): ?Cliente
    {
        if (!preg_match('/^(\d{1,3}?)(\d{8})$/', $wa, $m)) {
            return null;
        }
        $local = $m[2];
        $variantes = [$local, substr($local, 0, 4).' '.substr($local, 4), substr($local, 0, 4).'-'.substr($local, 4)];

        return Cliente::whereIn('telefono', $variantes)->where(fn ($q) => $q->where('telefono_codigo_pais', '+'.$m[1])->orWhereNull('telefono_codigo_pais'))->orderByDesc('id')->first();
    }

    // ───────────── Plantillas: valores de las variables

    /** «buenos días», «buenas tardes» o «buenas noches», según la hora donde está la persona. */
    public static function saludo(?string $waId = null, ?\DateTimeInterface $cuando = null): string
    {
        $zona = config('app.timezone');
        foreach (['507' => 'America/Panama', '593' => 'America/Guayaquil', '52' => 'America/Mexico_City', '57' => 'America/Bogota', '51' => 'America/Lima', '34' => 'Europe/Madrid'] as $pre => $z) {
            if ($waId && str_starts_with($waId, (string) $pre)) {
                $zona = $z;
                break;
            }
        }
        $h = (int) \Illuminate\Support\Carbon::instance($cuando ?? now())->timezone($zona)->format('G');

        return $h < 4 ? 'buenas noches' : ($h < 12 ? 'buenos días' : ($h < 18 ? 'buenas tardes' : 'buenas noches'));
    }

    public function valor(string $campo, ?Cliente $c, ?string $waId = null, ?\DateTimeInterface $cuando = null): string
    {
        return match ($campo) {
            'primer_nombre' => (string) ($c?->primer_nombre ?? ''),
            'nombre_completo' => (string) ($c?->nombreCompleto() ?? ''),
            'profesion' => (string) ($c?->profesion ?? ''),
            'correo' => (string) ($c?->correo ?? ''),
            'saludo' => self::saludo($waId, $cuando),
            'negocio' => (string) (Configuracion::actual()->nombre_negocio ?: config('app.name')),
            'fecha' => now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY'),
            default => '',
        };
    }

    /** Valores finales de cada variable: los automáticos salen del cliente; los «libres», de lo escrito. */
    public function valores(Plantilla $p, ?Cliente $c, array $escritos, ?string $waId = null, ?\DateTimeInterface $cuando = null): array
    {
        $out = [];
        for ($i = 1; $i <= $p->cantidadVariables(); $i++) {
            $campo = $p->variables[$i] ?? 'libre';
            $v = trim((string) ($escritos[$i] ?? ''));
            if ($v === '' && $campo !== 'libre') {
                $v = $this->valor($campo, $c, $waId, $cuando);
            }
            if ($v === '') {
                throw new RuntimeException("Falta el dato {{{$i}}} de la plantilla.");
            }
            // WhatsApp no acepta saltos de línea ni más de 4 espacios seguidos dentro de una variable.
            $out[$i] = mb_substr(preg_replace('/\s{2,}|\R/u', ' ', $v), 0, 1000);
        }

        return $out;
    }

    public static function texto(Plantilla $p, array $valores): string
    {
        $t = preg_replace_callback('/\{\{(\d+)\}\}/', fn ($m) => $valores[(int) $m[1]] ?? $m[0], $p->cuerpo);

        return trim(($p->encabezado === 'TEXT' && $p->encabezado_texto ? '*'.$p->encabezado_texto."*\n" : '').$t.($p->pie ? "\n_".$p->pie.'_' : ''));
    }

    // ───────────── Crear mensajes

    private function nuevo(Contacto $k, User $u, array $datos, ?\DateTimeInterface $cuando): Mensaje
    {
        $programado = $cuando && $cuando > now()->addSeconds(30);

        return Mensaje::create($datos + [
            'contacto_id' => $k->id, 'user_id' => $u->id, 'direccion' => 'out',
            'estado' => $programado ? 'programado' : 'pendiente', 'programado_para' => $programado ? $cuando : null,
        ]);
    }

    public function enviarTexto(Contacto $k, string $texto, User $u, ?\DateTimeInterface $cuando = null, ?string $respondeA = null, bool $conSaludo = false): Mensaje
    {
        $texto = trim($texto);
        if ($texto === '' || mb_strlen($texto) > 4096) {
            throw new RuntimeException('El mensaje debe tener entre 1 y 4096 letras.');
        }
        $m = $this->nuevo($k, $u, ['tipo' => 'text', 'cuerpo' => $texto, 'datos' => array_filter(['responde_a' => $respondeA, 'con_saludo' => $conSaludo]) ?: null], $cuando);

        return $m->estado === 'pendiente' ? $this->despachar($m) : $m;
    }

    public const SOLO_PRUEBA = '«hello_world» es una plantilla de ejemplo de Meta: solo sale desde los números de prueba. Cree su propia plantilla en Plantillas y espere a que Meta la apruebe.';

    public function enviarPlantilla(Contacto $k, Plantilla $p, array $escritos, User $u, ?\DateTimeInterface $cuando = null, ?array $archivo = null, array $botones = []): Mensaje
    {
        if (!$p->aprobada()) {
            throw new RuntimeException('La plantilla «'.$p->nombre.'» todavía no está aprobada por Meta.');
        }
        if ($p->deEjemplo()) {
            throw new RuntimeException(self::SOLO_PRUEBA);
        }
        if (in_array($p->encabezado, ['DOCUMENT', 'IMAGE'], true) && !$archivo) {
            throw new RuntimeException('Esta plantilla lleva un archivo en el encabezado: adjunte uno o envíe el CV.');
        }
        $valores = $this->valores($p, $k->cliente, $escritos, $k->wa_id, $cuando);
        $datos = ['valores' => $valores] + ($botones ? ['botones' => array_values($botones)] : []);
        $m = $this->nuevo($k, $u, ['tipo' => 'template', 'plantilla_id' => $p->id, 'cuerpo' => self::texto($p, $valores), 'datos' => $datos] + ($archivo ?? []), $cuando);

        return $m->estado === 'pendiente' ? $this->despachar($m) : $m;
    }

    /** Guarda el archivo y devuelve los campos del mensaje. */
    public function guardarArchivo(UploadedFile|string $f, ?string $nombre = null, ?string $mime = null): array
    {
        $ruta = 'whatsapp/'.now()->format('Y/m').'/'.Str::random(32);
        if ($f instanceof UploadedFile) {
            $mime = $f->getMimeType();
            $nombre = $nombre ?: $f->getClientOriginalName();
            Storage::disk('local')->put($ruta, file_get_contents($f->getRealPath()));
        } else {
            Storage::disk('local')->put($ruta, $f);
        }
        if (!isset(self::TIPOS_ARCHIVO[$mime])) {
            Storage::disk('local')->delete($ruta);
            throw new RuntimeException('Ese tipo de archivo no se puede enviar por WhatsApp.');
        }
        $nombre = mb_substr(preg_replace('/[^\p{L}\p{N} ._()\-]/u', '', (string) $nombre) ?: 'archivo', 0, 200);

        return ['archivo' => $ruta, 'archivo_nombre' => $nombre, 'archivo_mime' => $mime];
    }

    public function enviarArchivo(Contacto $k, array $archivo, ?string $leyenda, User $u, ?\DateTimeInterface $cuando = null, bool $conSaludo = false, ?string $respondeA = null): Mensaje
    {
        $tipo = self::TIPOS_ARCHIVO[$archivo['archivo_mime']] ?? 'document';
        $m = $this->nuevo($k, $u, ['tipo' => $tipo, 'cuerpo' => $leyenda ? mb_substr(trim($leyenda), 0, 1024) : null, 'datos' => array_filter(['con_saludo' => $conSaludo, 'responde_a' => $respondeA]) ?: null] + $archivo, $cuando);

        return $m->estado === 'pendiente' ? $this->despachar($m) : $m;
    }

    /**
     * Nota de voz: WhatsApp la muestra como tal (micrófono y onda) solo si es OGG con OPUS y un canal.
     * Lo que graba el navegador (WebM, MP4) se convierte con ffmpeg.
     */
    public function enviarVoz(Contacto $k, UploadedFile $f, int $duracion, array $ondas, User $u, ?string $respondeA = null, bool $conSaludo = false): Mensaje
    {
        $dir = storage_path('app/tmp-audio');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $ogg = $dir.'/'.Str::random(24).'.ogg';
        try {
            \App\Services\ChatAdjunto::ffmpeg(['-i', $f->getRealPath(), '-vn', '-map_metadata', '-1', '-ac', '1', '-ar', '48000', '-c:a', 'libopus', '-b:a', '32k', '-application', 'voip', $ogg], 90);
            $archivo = $this->guardarArchivo((string) file_get_contents($ogg), 'Nota de voz.ogg', 'audio/ogg');
        } catch (\Throwable $e) {
            report($e);
            throw new RuntimeException('No se pudo preparar la nota de voz. Grábela de nuevo.');
        } finally {
            @unlink($ogg);
        }
        $datos = array_filter(['voz' => true, 'duracion' => $duracion, 'ondas' => array_map('intval', array_slice($ondas, 0, 64)), 'responde_a' => $respondeA, 'con_saludo' => $conSaludo]);
        $m = $this->nuevo($k, $u, ['tipo' => 'audio', 'datos' => $datos] + $archivo, null);

        return $this->despachar($m);
    }

    /** Reacción a un mensaje (vacía = quitarla). Como en WhatsApp, una sola por mensaje y solo con la conversación abierta. */
    public function reaccionar(Mensaje $m, ?string $emoji): Mensaje
    {
        $k = $m->contacto;
        if (!$m->wamid || $k->no_contactar) {
            throw new RuntimeException('No se puede reaccionar a este mensaje.');
        }
        if (!$k->ventanaAbierta()) {
            throw new RuntimeException('Solo se puede reaccionar dentro de las 24 horas desde el último mensaje del cliente.');
        }
        $this->api->post(Cuenta::actual()->phone_number_id.'/messages', ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $k->wa_id, 'type' => 'reaction', 'reaction' => ['message_id' => $m->wamid, 'emoji' => (string) $emoji]]);
        self::anotarReaccion($m, 'yo', $emoji);

        return $m;
    }

    public static function anotarReaccion(Mensaje $m, string $quien, ?string $emoji): void
    {
        $d = $m->datos ?? [];
        $d['reacciones'] = array_filter([$quien => $emoji ?: null] + ($d['reacciones'] ?? []));
        $m->update(['datos' => array_filter($d, fn ($v) => $v !== []) ?: null]);
    }

    /** El CV del cliente en PDF. Con la ventana de 24 h cerrada se manda con una plantilla con documento. */
    public function enviarCv(Contacto $k, Cliente $c, User $u, array $opciones, ?string $leyenda = null, ?Plantilla $p = null, array $escritos = [], ?\DateTimeInterface $cuando = null): Mensaje
    {
        $diseno = array_key_exists($opciones['diseno'] ?? '', CvDatos::DISENOS) ? $opciones['diseno'] : 'pro';
        $pdf = app(PostulacionPdf::class)->generar($c, $u, ['diseno' => $diseno, 'paleta' => null, 'foto' => $diseno !== 'ats', 'idioma' => ($opciones['idioma'] ?? 'es') === 'en' ? 'en' : 'es']);
        $archivo = $this->guardarArchivo($pdf, 'CV_'.Str::slug($c->nombreCompleto(), '_').'.pdf', 'application/pdf');
        if ($p) {
            if ($p->encabezado !== 'DOCUMENT') {
                Storage::disk('local')->delete($archivo['archivo']);
                throw new RuntimeException('Para mandar el CV con plantilla, la plantilla debe llevar un documento en el encabezado.');
            }

            return $this->enviarPlantilla($k, $p, $escritos, $u, $cuando, $archivo);
        }

        return $this->enviarArchivo($k, $archivo, $leyenda ?? 'Hola '.$c->primer_nombre.', aquí está su currículum.', $u, $cuando);
    }

    /**
     * Una plantilla a varios destinatarios (envío regular, no masivo: hasta 100 por vez).
     * Los primeros 10 salen de una vez; los demás quedan en cola con unos segundos entre cada uno
     * y los envía el programador de tareas. Con «CV de cada cliente», el PDF se genera al enviar.
     *
     * @param  iterable<Contacto>  $contactos
     */
    public function enviarPlantillaVarios(Plantilla $p, iterable $contactos, array $escritos, User $u, ?\DateTimeInterface $cuando = null, ?UploadedFile $archivo = null, ?array $cv = null): array
    {
        if (!$p->aprobada()) {
            throw new RuntimeException('La plantilla «'.$p->nombre.'» todavía no está aprobada por Meta.');
        }
        if ($p->deEjemplo()) {
            throw new RuntimeException(self::SOLO_PRUEBA);
        }
        if ($p->esDelSistema()) {
            throw new RuntimeException('Esa plantilla la usa el sistema solo (códigos y avisos de CV/tarjeta).');
        }
        $conArchivo = in_array($p->encabezado, ['DOCUMENT', 'IMAGE'], true);
        if ($conArchivo && !$archivo && !($cv && $p->encabezado === 'DOCUMENT')) {
            throw new RuntimeException('Esta plantilla lleva un archivo en el encabezado: adjunte uno o elija «el CV de cada cliente».');
        }
        $base = $archivo && $conArchivo ? $this->guardarArchivo($archivo) : null;
        $r = ['enviados' => 0, 'programados' => 0, 'fallidos' => [], 'saltados' => []];
        $inicio = $cuando && $cuando > now()->addSeconds(30) ? \Illuminate\Support\Carbon::instance($cuando) : null;
        $i = 0;
        try {
            foreach ($contactos as $k) {
                $k->loadMissing('cliente');
                $nombre = $k->nombre();
                if ($k->no_contactar) {
                    $r['saltados'][] = [$nombre, 'Pidió no recibir mensajes (BAJA).'];
                    continue;
                }
                if ($cv && !$base && !$k->cliente) {
                    $r['saltados'][] = [$nombre, 'No es un cliente registrado: no hay CV que adjuntar.'];
                    continue;
                }
                try {
                    $valores = $this->valores($p, $k->cliente, $escritos, $k->wa_id, $inicio);
                } catch (RuntimeException $e) {
                    $r['saltados'][] = [$nombre, $e->getMessage().' (no se encontró en su ficha)'];
                    continue;
                }
                $datos = ['valores' => $valores] + ($cv && !$base ? ['cv' => $cv] : []);
                $copia = [];
                if ($base) {
                    $ruta = 'whatsapp/'.now()->format('Y/m').'/'.Str::random(32);
                    Storage::disk('local')->copy($base['archivo'], $ruta);
                    $copia = ['archivo' => $ruta] + $base;
                }
                // Los primeros 10 salen ya; el resto, en cola cada 3 segundos (o desde la hora elegida).
                $cuandoEste = $inicio ? $inicio->copy()->addSeconds($i * 3) : ($i < 10 ? null : now()->addSeconds(40 + ($i - 10) * 3));
                $m = $this->nuevo($k, $u, ['tipo' => 'template', 'plantilla_id' => $p->id, 'cuerpo' => self::texto($p, $valores), 'datos' => $datos] + $copia, $cuandoEste);
                $i++;
                if ($m->estado === 'programado') {
                    $r['programados']++;
                    continue;
                }
                $m = $this->despachar($m);
                $m->estado === 'fallido' ? $r['fallidos'][] = [$nombre, $m->error] : $r['enviados']++;
            }
        } finally {
            if ($base) {
                Storage::disk('local')->delete($base['archivo']);
            }
        }
        \App\Models\Actividad::registrar('whatsapp_plantilla_envio', $p->nombre.': '.$r['enviados'].' enviados, '.$r['programados'].' en cola');

        return $r;
    }

    // ───────────── Enviar a Meta

    public function despachar(Mensaje $m): Mensaje
    {
        $m->loadMissing('contacto.cliente', 'plantilla');
        $k = $m->contacto;
        try {
            $cuenta = Cuenta::actual();
            if (!$cuenta->conectada()) {
                throw new RuntimeException('WhatsApp no está vinculado.');
            }
            if ($k->no_contactar) {
                throw new RuntimeException('Este contacto pidió no recibir mensajes (escribió «BAJA»).');
            }
            if ($m->tipo !== 'template' && !$k->ventanaAbierta() && !empty($m->datos['con_saludo']) && Plantilla::delSistema('saludo')) {
                return $this->saludarPrimero($m);
            }
            if ($m->tipo !== 'template' && !$k->ventanaAbierta()) {
                throw new RuntimeException(Api::ERRORES[131047]);
            }
            if ($m->tipo === 'template' && !$k->ventanaAbierta()) {
                $this->revisarLimiteDiario($cuenta);
            }
            $this->prepararCv($m);
            $cuerpo = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $k->wa_id] + $this->contenido($m);
            if (!empty($m->datos['responde_a'])) {
                $cuerpo['context'] = ['message_id' => $m->datos['responde_a']];
            }
            $r = $this->api->post($cuenta->phone_number_id.'/messages', $cuerpo);
            $m->update(['wamid' => $r['messages'][0]['id'] ?? null, 'estado' => 'enviado', 'enviado_en' => now(), 'error' => null, 'programado_para' => null]);
            $k->update(['ultimo_mensaje_en' => now()]);
        } catch (RuntimeException $e) {
            $m->wamid = $m->getOriginal('wamid');
            $m->update(['estado' => 'fallido', 'error' => mb_substr($e->getMessage(), 0, 500)]);
            $k->update(['ultimo_mensaje_en' => now()]);
        }

        return $m->refresh();
    }

    /** Días que un mensaje espera a que el cliente toque «Ver mensaje». */
    public const DIAS_ESPERA = 7;

    /**
     * Inicio de conversación: el mensaje queda guardado y al cliente le llega la plantilla con «Ver mensaje».
     * Si ya tiene un aviso de hoy sin responder, no se le manda otro: los mensajes salen juntos.
     */
    private function saludarPrimero(Mensaje $m): Mensaje
    {
        $k = $m->contacto;
        $p = Plantilla::delSistema('saludo') ?? throw new RuntimeException('Falta la plantilla «Inicio de conversación»: créela en WhatsApp → Plantillas y espere la aprobación de Meta.');
        $yaAvisado = Mensaje::where('contacto_id', $k->id)->where('plantilla_id', $p->id)->whereIn('estado', ['enviado', 'entregado', 'leido'])->where('created_at', '>=', now()->subDay())->exists();
        if (!$yaAvisado) {
            $nombre = $k->cliente?->primer_nombre ?: trim(preg_replace('/[^\p{L} ]/u', '', explode(' ', trim((string) ($k->nombre_celular ?: $k->nombre_perfil)))[0]));
            $a = $this->enviarPlantilla($k, $p, [1 => $nombre ?: 'estimado cliente'], $m->usuario ?? User::where('rol', 'admin')->orderBy('id')->firstOrFail(), null, null, ['msj:ver']);
            if ($a->estado === 'fallido') {
                throw new RuntimeException($a->error ?: 'No se pudo enviar el aviso.');
            }
        }
        $m->update(['estado' => 'esperando', 'error' => null, 'programado_para' => null]);

        return $m->refresh();
    }

    /** El cliente tocó «Ver mensaje» (o escribió): salen, en orden, los mensajes que lo esperaban. */
    public function entregarEnEspera(Contacto $k): int
    {
        Mensaje::where('contacto_id', $k->id)->where('estado', 'esperando')
            ->where(fn ($q) => $k->no_contactar ? $q : $q->where('created_at', '<', now()->subDays(self::DIAS_ESPERA)))->update(['estado' => 'cancelado']);
        $n = 0;
        foreach (Mensaje::where('contacto_id', $k->id)->where('estado', 'esperando')->orderBy('id')->pluck('id') as $id) {
            // Se toma de forma atómica: si Meta repite el aviso o tocan dos veces, solo sale una vez.
            if (Mensaje::whereKey($id)->where('estado', 'esperando')->update(['estado' => 'pendiente'])) {
                $this->despachar(Mensaje::findOrFail($id));
                $n++;
            }
        }

        return $n;
    }

    /** «CV de cada cliente»: el PDF se genera justo antes de enviar. */
    private function prepararCv(Mensaje $m): void
    {
        $op = $m->datos['cv'] ?? null;
        if (!$op || $m->archivo) {
            return;
        }
        $c = $m->contacto->cliente ?? throw new RuntimeException('El contacto ya no está vinculado a un cliente.');
        $u = $m->usuario ?? User::where('rol', 'admin')->first();
        $diseno = array_key_exists($op['diseno'] ?? '', CvDatos::DISENOS) ? $op['diseno'] : 'pro';
        $pdf = app(PostulacionPdf::class)->generar($c, $u, ['diseno' => $diseno, 'paleta' => null, 'foto' => $diseno !== 'ats', 'idioma' => ($op['idioma'] ?? 'es') === 'en' ? 'en' : 'es']);
        $m->update($this->guardarArchivo($pdf, 'CV_'.Str::slug($c->nombreCompleto(), '_').'.pdf', 'application/pdf'));
    }

    private function revisarLimiteDiario(Cuenta $c): void
    {
        $hoy = Mensaje::where('direccion', 'out')->where('tipo', 'template')->whereIn('estado', ['enviado', 'entregado', 'leido'])->where('enviado_en', '>=', today())->count();
        if ($hoy >= $c->limite_diario) {
            throw new RuntimeException("Se llegó al tope diario de {$c->limite_diario} plantillas que usted definió. Se puede cambiar en Conexión.");
        }
    }

    private function contenido(Mensaje $m): array
    {
        $media = fn () => $m->archivo ? $this->api->subirArchivo(Storage::disk('local')->path($m->archivo), $m->archivo_mime, $m->archivo_nombre) : null;

        return match ($m->tipo) {
            'text' => ['type' => 'text', 'text' => ['preview_url' => (bool) preg_match('~https?://~', (string) $m->cuerpo), 'body' => $m->cuerpo]],
            'document' => ['type' => 'document', 'document' => array_filter(['id' => $media(), 'filename' => $m->archivo_nombre, 'caption' => $m->cuerpo])],
            'image', 'video' => ['type' => $m->tipo, $m->tipo => array_filter(['id' => $media(), 'caption' => $m->cuerpo])],
            'audio' => ['type' => 'audio', 'audio' => ['id' => $media()] + (!empty($m->datos['voz']) ? ['voice' => true] : [])],
            'template' => ['type' => 'template', 'template' => $this->plantillaApi($m, $media)],
            default => throw new RuntimeException('Tipo de mensaje no admitido.'),
        };
    }

    private function plantillaApi(Mensaje $m, \Closure $media): array
    {
        $p = $m->plantilla ?? throw new RuntimeException('La plantilla ya no existe.');
        $componentes = [];
        if (in_array($p->encabezado, ['DOCUMENT', 'IMAGE'], true)) {
            $tipo = strtolower($p->encabezado);
            $componentes[] = ['type' => 'header', 'parameters' => [['type' => $tipo, $tipo => array_filter(['id' => $media(), 'filename' => $tipo === 'document' ? $m->archivo_nombre : null])]]];
        }
        $valores = $m->datos['valores'] ?? [];
        if ($valores) {
            $componentes[] = ['type' => 'body', 'parameters' => array_values(array_map(fn ($v) => ['type' => 'text', 'text' => $v], $valores))];
        }
        // Botones de respuesta rápida: lo que vuelve cuando el cliente toca cada uno.
        foreach ($m->datos['botones'] ?? [] as $i => $payload) {
            $componentes[] = ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => (string) $i, 'parameters' => [['type' => 'payload', 'payload' => (string) $payload]]];
        }

        return array_filter(['name' => $p->nombre, 'language' => ['code' => $p->idioma], 'components' => $componentes ?: null]);
    }

    /** Envía los programados que ya tocan (lo llama el programador de tareas cada minuto). */
    public function enviarProgramados(): int
    {
        $n = 0;
        Mensaje::where('estado', 'programado')->where('programado_para', '<=', now())->orderBy('programado_para')->limit(50)->pluck('id')->each(function ($id) use (&$n) {
            $m = DB::transaction(function () use ($id) {
                $m = Mensaje::whereKey($id)->lockForUpdate()->first();
                if (!$m || $m->estado !== 'programado') {
                    return null;
                }
                $m->update(['estado' => 'pendiente']);

                return $m;
            });
            if ($m) {
                $this->despachar($m);
                $n++;
            }
        });

        return $n;
    }

    /** Marca como leído en el teléfono del cliente (doble check azul) lo último que escribió. */
    public function marcarLeido(Contacto $k): void
    {
        $k->update(['no_leidos' => 0]);
        $ultimo = $k->mensajes()->where('direccion', 'in')->whereNotNull('wamid')->latest('id')->value('wamid');
        if (!$ultimo || !Cuenta::actual()->conectada() || Cache::has('wa:leido:'.$ultimo)) {
            return;
        }
        try {
            $this->api->post(Cuenta::actual()->phone_number_id.'/messages', ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $ultimo]);
            Cache::put('wa:leido:'.$ultimo, 1, now()->addDays(2));
        } catch (RuntimeException) {
        }
    }
}
