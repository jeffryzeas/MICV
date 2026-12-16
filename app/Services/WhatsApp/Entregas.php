<?php

namespace App\Services\WhatsApp;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\Tarjeta;
use App\Models\User;
use App\Models\WhatsApp\Contacto;
use App\Models\WhatsApp\Entrega;
use App\Models\WhatsApp\Mensaje;
use App\Models\WhatsApp\Plantilla;
use App\Services\CvDatos;
use App\Services\ImportarCv\Analizador;
use App\Services\PostulacionPdf;
use App\Services\TarjetaRender;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Envío del CV o de la tarjeta con confirmación:
 *  1. Al cliente le llega «Hola Ana, … tiene listo su currículum. ¿Desea recibirlo ahora?» con los botones Sí / No.
 *  2. Si toca «Sí» (o escribe «sí»), el sistema le manda el documento en ese momento.
 * Si el cliente escribió en las últimas 24 h, el documento se manda directo, sin preguntar.
 */
class Entregas
{
    /** Lo que cuenta como «sí» cuando el cliente escribe en vez de tocar el botón. */
    private const SI = ['si', 'sii', 'siii', 'si por favor', 'si porfa', 'si gracias', 'si enviarmelo', 'si envielo', 'si mandelo', 'si claro', 'claro', 'dale', 'ok', 'okay', 'de acuerdo', 'enviar', 'envielo', 'mandelo', 'yes', 'si quiero', 'lo quiero'];

    private const NO = ['no', 'no gracias', 'no por ahora', 'ahora no', 'no quiero'];

    public function __construct(private Mensajeria $wa)
    {
    }

    /**
     * Ofrece el documento. Devuelve la entrega y si salió directo (ventana abierta) o con el aviso.
     *
     * @param  array{diseno?:string, idioma?:string, hoja?:bool}  $opciones
     */
    public function ofrecer(Contacto $k, Cliente $c, string $tipo, array $opciones, User $u, bool $preguntarSiempre = false): Entrega
    {
        if (!isset(Entrega::TIPOS[$tipo])) {
            throw new RuntimeException('Tipo de documento desconocido.');
        }
        if ($k->no_contactar) {
            throw new RuntimeException('Este contacto pidió no recibir mensajes (escribió «BAJA»).');
        }
        $opciones = $this->limpiar($tipo, $opciones);
        $e = Entrega::create(['contacto_id' => $k->id, 'cliente_id' => $c->id, 'user_id' => $u->id, 'tipo' => $tipo, 'opciones' => $opciones,
            'token' => Str::random(24), 'estado' => 'esperando']);

        if ($k->ventanaAbierta() && !$preguntarSiempre) {
            $e->update(['estado' => 'enviando', 'respondido_en' => now()]);
            $this->entregar($e);
            Actividad::registrar('whatsapp_'.$tipo, '#'.$c->id.' directo');

            return $e->refresh();
        }

        $p = Plantilla::delSistema('aviso');
        if (!$p) {
            $e->delete();
            throw new RuntimeException('El cliente no ha escrito en las últimas 24 h. Para preguntarle si quiere recibirlo, cree la plantilla «Documento listo» en WhatsApp → Plantillas → Plantillas del sistema y espere la aprobación de Meta.');
        }
        // Un aviso nuevo reemplaza al anterior del mismo documento que seguía esperando.
        Entrega::where('contacto_id', $k->id)->where('tipo', $tipo)->where('estado', 'esperando')->whereKeyNot($e->id)->update(['estado' => 'vencido']);
        $m = $this->wa->enviarPlantilla($k, $p, [3 => Entrega::TIPOS[$tipo]], $u, null, null, ['micv:'.$e->token.':si', 'micv:'.$e->token.':no']);
        $e->update(['aviso_id' => $m->id] + ($m->estado === 'fallido' ? ['estado' => 'fallido', 'error' => $m->error] : []));
        Actividad::registrar('whatsapp_'.$tipo, '#'.$c->id.' aviso');

        return $e->refresh();
    }

    /** Se llama con cada mensaje que llega: si es la respuesta a un aviso, actúa. */
    public function alRecibir(Mensaje $in): ?Entrega
    {
        $k = $in->contacto;
        $payload = (string) ($in->datos['payload'] ?? '');
        $e = null;
        $respuesta = null;
        if (preg_match('/^micv:([A-Za-z0-9]{24}):(si|no)$/', $payload, $m)) {
            $e = Entrega::where('token', $m[1])->where('contacto_id', $k->id)->first();
            $respuesta = $m[2];
        } else {
            $plano = trim(preg_replace('/[^a-z ]/', '', Analizador::plano((string) $in->cuerpo)));
            $respuesta = in_array($plano, self::SI, true) ? 'si' : (in_array($plano, self::NO, true) ? 'no' : null);
            if ($respuesta) {
                $e = Entrega::where('contacto_id', $k->id)->where('estado', 'esperando')->where('created_at', '>=', now()->subDays(Entrega::DIAS))->latest('id')->first();
            }
        }
        if (!$e || !$respuesta) {
            return null;
        }
        if ($e->estado !== 'esperando') {
            return $e; // ya se respondió antes (Meta puede repetir el aviso o el cliente tocar dos veces)
        }
        if ($e->vencida()) {
            $e->update(['estado' => 'vencido']);
            $this->responder($k, $e, 'Este aviso ya venció. Escríbanos y con gusto se lo volvemos a enviar.');

            return $e;
        }
        // Se toma la entrega de forma atómica: si llegan dos «Sí» seguidos, solo uno envía.
        $nuevo = $respuesta === 'si' ? 'enviando' : 'rechazado';
        if (!Entrega::whereKey($e->id)->where('estado', 'esperando')->update(['estado' => $nuevo, 'respondido_en' => now()])) {
            return $e->refresh();
        }
        $e->refresh();
        if ($respuesta === 'no') {
            $this->responder($k, $e, 'Entendido, no se lo enviaremos. Si cambia de opinión, solo escríbanos.');

            return $e;
        }
        $this->entregar($e);

        return $e->refresh();
    }

    /** Genera el documento y lo envía (la ventana de 24 h está abierta: el cliente acaba de responder). */
    public function entregar(Entrega $e): void
    {
        $e->loadMissing('contacto', 'cliente', 'usuario');
        $k = $e->contacto;
        $u = $this->usuario($e);
        try {
            $c = $e->cliente ?? throw new RuntimeException('El cliente ya no existe.');
            $nombre = $c->primer_nombre ?: $c->nombreCompleto();
            if ($e->tipo === 'cv') {
                $op = $e->opciones ?? [];
                $diseno = array_key_exists($op['diseno'] ?? '', CvDatos::DISENOS) ? $op['diseno'] : 'pro';
                $pdf = app(PostulacionPdf::class)->generar($c, $u, ['diseno' => $diseno, 'paleta' => $op['paleta'] ?? null, 'foto' => $diseno !== 'ats' && ($op['foto'] ?? true), 'idioma' => ($op['idioma'] ?? 'es') === 'en' ? 'en' : 'es']);
                $archivo = $this->wa->guardarArchivo($pdf, 'CV_'.Str::slug($c->nombreCompleto(), '_').'.pdf', 'application/pdf');
                $m = $this->wa->enviarArchivo($k, $archivo, $op['texto'] ?? "¡Listo, {$nombre}! Aquí está su currículum. Mucho éxito.", $u);
            } else {
                $t = Tarjeta::de($c);
                [$png, $mime, $archivoNombre] = TarjetaRender::archivo($t, 'png');
                $m = $this->wa->enviarArchivo($k, $this->wa->guardarArchivo($png, $archivoNombre, $mime), $e->opciones['texto'] ?? "¡Listo, {$nombre}! Aquí está su tarjeta de presentación.", $u);
                if ($m->estado !== 'fallido' && !empty($e->opciones['hoja'])) {
                    [$pdf, $mime2, $nombre2] = TarjetaRender::archivo($t, 'hoja');
                    $this->wa->enviarArchivo($k, $this->wa->guardarArchivo($pdf, $nombre2, $mime2), 'Hoja para imprimir: 10 tarjetas en tamaño carta. Imprima a tamaño real (100 %).', $u);
                }
            }
            $e->update($m->estado === 'fallido'
                ? ['estado' => 'fallido', 'documento_id' => $m->id, 'error' => $m->error]
                : ['estado' => 'enviado', 'documento_id' => $m->id, 'error' => null]);
            if ($m->estado !== 'fallido' && $e->tipo === 'cv' && in_array($k->etapa, ['nuevo', 'interesado', 'en_proceso'], true)) {
                $k->update(['etapa' => 'cv_enviado']);
            }
        } catch (\Throwable $ex) {
            report($ex);
            $e->update(['estado' => 'fallido', 'error' => mb_substr($ex instanceof RuntimeException ? $ex->getMessage() : 'No se pudo generar el documento.', 0, 500)]);
        }
    }

    /** Reintenta una entrega que falló (o la vuelve a ofrecer si ya no hay ventana). */
    public function reintentar(Entrega $e, User $u): Entrega
    {
        $e->loadMissing('contacto', 'cliente');
        if ($e->estado !== 'fallido') {
            throw new RuntimeException('Esa entrega no falló.');
        }
        $c = $e->cliente ?? throw new RuntimeException('El cliente ya no existe.');
        if ($e->respondido_en && $e->contacto->ventanaAbierta()) {
            $e->update(['estado' => 'enviando', 'error' => null]);
            $this->entregar($e);

            return $e->refresh();
        }
        $e->update(['estado' => 'vencido']);

        return $this->ofrecer($e->contacto, $c, $e->tipo, $e->opciones ?? [], $u);
    }

    private function responder(Contacto $k, Entrega $e, string $texto): void
    {
        try {
            $this->wa->enviarTexto($k, $texto, $this->usuario($e));
        } catch (RuntimeException) {
        }
    }

    private function usuario(Entrega $e): User
    {
        return $e->usuario ?? User::where('rol', 'admin')->orderBy('id')->firstOrFail();
    }

    private function limpiar(string $tipo, array $o): array
    {
        if ($tipo === 'cv') {
            $paleta = (string) ($o['paleta'] ?? '');

            return array_filter([
                'diseno' => array_key_exists($o['diseno'] ?? '', CvDatos::DISENOS) ? $o['diseno'] : 'pro',
                'idioma' => ($o['idioma'] ?? 'es') === 'en' ? 'en' : 'es',
                'paleta' => $paleta === 'cyber' || array_key_exists($paleta, \App\Models\Configuracion::PALETAS_PRO) ? $paleta : null,
                'texto' => isset($o['texto']) && trim((string) $o['texto']) !== '' ? mb_substr(trim($o['texto']), 0, 1024) : null,
            ], fn ($v) => $v !== null) + ['foto' => !array_key_exists('foto', $o) || filter_var($o['foto'], FILTER_VALIDATE_BOOLEAN)];
        }

        return array_filter([
            'hoja' => !empty($o['hoja']),
            'texto' => isset($o['texto']) && trim((string) $o['texto']) !== '' ? mb_substr(trim($o['texto']), 0, 1024) : null,
        ]);
    }
}
