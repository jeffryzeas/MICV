<?php

namespace App\Services\Reciclaje;

use App\Models\Cyber;
use App\Models\Reciclaje\Aviso;
use App\Models\Reciclaje\PerfilNegocio;
use App\Models\User;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Plantilla;
use App\Services\WhatsApp\Mensajeria;
use App\Support\Negocios;
use App\Support\Pais;
use App\Support\Reciclaje;
use App\Support\Reciclaje\Sms;
use App\Models\Reciclaje\Solvente;
use App\Models\Reciclaje\SolventeConsumo;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Avisos por WhatsApp (API oficial de Meta, la cuenta de MiCV). Solo texto:
 *  - Reporte de la tarde al jefe: los MISMOS mensajes del módulo «Mensajes / SMS» (resumen del día,
 *    pichingas y consumo de cada solvente), sin cambiarles nada.
 *    Si el jefe escribió en las últimas 24 h se mandan directo. Si no, Meta exige una plantilla:
 *    le llega un aviso corto con el botón «Ver mensajes» y, al tocarlo, se le mandan los textos.
 *  - Felicitación de cumpleaños al personal y a los contactos de los clientes.
 */
class Avisos
{
    public function __construct(private ResumenDia $resumen, private Mensajeria $wa)
    {
    }

    /** Hora local de la recicladora. */
    public static function ahora(?Cyber $c = null): Carbon
    {
        return now(Negocios::ZONAS[$c?->pais ?? 'CR'] ?? config('app.timezone'));
    }

    /** ¿Se puede mandar por WhatsApp? [listo, motivo] */
    public static function estadoWhatsApp(string $plantilla): array
    {
        try {
            if (!Cuenta::actual()->conectada()) {
                return [false, 'WhatsApp no está vinculado en MiCV (módulo WhatsApp).'];
            }
        } catch (\Throwable) {
            return [false, 'WhatsApp no está configurado.'];
        }
        $p = Plantilla::where('nombre', Plantilla::SISTEMA[$plantilla])->orderByRaw("CASE WHEN idioma = 'es' THEN 0 ELSE 1 END")->first();
        if (!$p) {
            return [false, 'Falta crear la plantilla en Meta (botón «Crear plantillas»).'];
        }
        if (!$p->aprobada()) {
            return [false, 'La plantilla está '.($p->estado === 'REJECTED' ? 'rechazada por Meta' : 'en revisión en Meta').'.'];
        }

        return [true, 'Listo para enviar por WhatsApp.'];
    }

    private function remitente(Cyber $c, ?User $u): User
    {
        return $u ?? User::where('cyber_id', $c->id)->where('rol', 'cyber')->whereNull('encargado_id')->orderBy('id')->first()
            ?? User::where('rol', 'admin')->orderBy('id')->firstOrFail();
    }

    private function codigoPais(Cyber $c): string
    {
        return Pais::de($c->pais ?: 'CR')['telefono'] ?? '+506';
    }

    public const INCLUIR = ['resumen' => 'Resumen del día (pintura, thinner, estañones lavados)', 'pichingas' => 'Pichingas lavadas e inventario', 'solventes' => 'Consumo de cada solvente'];

    /** Los mismos textos del módulo «Mensajes / SMS», tal cual. @return array<int,string> */
    public function textos(Carbon $fecha, ?array $incluir = null): array
    {
        $incluir ??= array_keys(self::INCLUIR);
        $mods = Reciclaje::habilitados(Reciclaje::negocio());
        $t = [];
        if (in_array('resumen', $incluir, true)) {
            $t[] = Sms::resumenDia($fecha);
        }
        if (in_array('pichingas', $incluir, true) && in_array('rec_pichingas', $mods, true)) {
            $t[] = Sms::pichingas($fecha, null);
        }
        if (in_array('solventes', $incluir, true) && in_array('rec_solventes', $mods, true)) {
            // Igual que «Mensajes / SMS»: activos y los que se terminaron ese día.
            $sv = Solvente::where(fn ($q) => $q->where('estado', 'activo')->orWhereDate('fecha_finalizado', $fecha->toDateString()))->orderBy('nombre')->get();
            foreach ($sv as $s) {
                if (SolventeConsumo::where('solvente_id', $s->id)->whereDate('fecha', $fecha->toDateString())->exists() || optional($s->fecha_finalizado)->isSameDay($fecha)) {
                    $t[] = $s->textoSms();
                }
            }
        }

        return array_values(array_filter(array_map(fn ($x) => mb_substr(trim($x), 0, 4096), $t)));
    }

    /**
     * Envía el reporte del día (solo texto) a los números configurados.
     *
     * @return array<int, array{nombre:string, ok:bool, detalle:string}>
     */
    public function enviarResumen(Cyber $c, Carbon $fecha, ?User $u = null, bool $automatico = false): array
    {
        $perfil = PerfilNegocio::actual();
        $destinos = array_values(array_filter((array) $perfil->aviso_destinos, fn ($x) => trim((string) ($x['telefono'] ?? '')) !== ''));
        if (!$destinos) {
            throw new RuntimeException('Agregue al menos un número de WhatsApp para recibir el reporte.');
        }
        if ($automatico && !$perfil->aviso_sin_movimiento && !$this->resumen->datos($fecha)['hay_movimiento']) {
            return [['nombre' => '—', 'ok' => true, 'detalle' => 'Sin movimientos: no se envió.']];
        }
        $textos = $this->textos($fecha, $perfil->aviso_incluir);
        if (!$textos) {
            throw new RuntimeException('No hay mensajes para enviar (revise qué mensajes incluir).');
        }
        $res = [];
        foreach ($destinos as $x) {
            $nom = trim((string) ($x['nombre'] ?? '')) ?: 'Jefe';
            $aviso = Aviso::create(['tipo' => 'resumen', 'fecha' => $fecha->toDateString(), 'nombre' => $nom, 'telefono' => $x['telefono'], 'user_id' => $u?->id,
                'canal' => 'whatsapp', 'estado' => 'pendiente']);
            try {
                $k = $this->wa->contactoDeNumero((string) $x['telefono'], $this->codigoPais($c));
                $aviso->update(['referencia' => 'wa:'.$k->wa_id]);
                if ($k->ventanaAbierta()) {
                    // Escribió hace menos de 24 h: se mandan los textos directo.
                    $res[] = ['nombre' => $nom] + $this->mandarTextos($aviso, $k, $textos, $this->remitente($c, $u));
                    continue;
                }
                [$listo, $motivo] = self::estadoWhatsApp('rec_resumen');
                if (!$listo) {
                    throw new RuntimeException($motivo.' (el jefe no ha escrito en las últimas 24 h; sin la plantilla Meta no deja mandarle mensajes).');
                }
                // Avisos viejos que seguían esperando quedan vencidos.
                Aviso::where('tipo', 'resumen')->where('referencia', 'wa:'.$k->wa_id)->where('estado', 'esperando')->whereKeyNot($aviso->id)->update(['estado' => 'vencido']);
                $m = $this->wa->enviarPlantilla($k, Plantilla::delSistema('rec_resumen'), [
                    1 => explode(' ', $nom)[0],
                    2 => $fecha->locale('es')->isoFormat('dddd D [de] MMMM'),
                    3 => (string) ($perfil->nombre ?: $c->nombre),
                ], $this->remitente($c, $u), null, null, ['rec:'.$aviso->id]);
                $ok = $m->estado !== 'fallido';
                $aviso->update(['estado' => $ok ? 'esperando' : 'fallido', 'mensaje_id' => $m->id, 'detalle' => $ok ? 'Aviso enviado: los mensajes salen cuando toque «Ver mensajes».' : $m->error]);
                $res[] = ['nombre' => $nom, 'ok' => $ok, 'detalle' => $ok ? 'Le llegó el aviso; al tocar «Ver mensajes» recibe los '.count($textos).' mensajes.' : (string) $m->error];
            } catch (\Throwable $e) {
                $aviso->update(['estado' => 'fallido', 'detalle' => mb_substr($e->getMessage(), 0, 500)]);
                $res[] = ['nombre' => $nom, 'ok' => false, 'detalle' => $e->getMessage()];
            }
        }

        return $res;
    }

    /** @return array{ok:bool, detalle:string} */
    private function mandarTextos(Aviso $aviso, \App\Models\WhatsApp\Contacto $k, array $textos, User $u): array
    {
        $ultimo = null;
        $fallos = 0;
        foreach ($textos as $t) {
            $ultimo = $this->wa->enviarTexto($k, $t, $u);
            $fallos += $ultimo->estado === 'fallido' ? 1 : 0;
        }
        $ok = $fallos === 0;
        $aviso->update(['estado' => $ok ? 'enviado' : 'fallido', 'mensaje_id' => $ultimo?->id,
            'detalle' => $ok ? count($textos).' mensaje(s) enviados por WhatsApp.' : ($ultimo?->error ?: 'No se pudieron enviar todos los mensajes.')]);

        return ['ok' => $ok, 'detalle' => $ok ? count($textos).' mensaje(s) enviados por WhatsApp.' : (string) $aviso->detalle];
    }

    /** El jefe tocó «Ver mensajes» (o escribió) después del aviso: se le mandan los textos del día. */
    public function alResponder(\App\Models\WhatsApp\Mensaje $in): bool
    {
        $k = $in->contacto;
        $payload = (string) ($in->datos['payload'] ?? '');
        $q = Aviso::withoutGlobalScopes()->where('tipo', 'resumen')->where('estado', 'esperando')->where('created_at', '>=', now()->subDays(3));
        $aviso = str_starts_with($payload, 'rec:')
            ? (clone $q)->whereKey((int) substr($payload, 4))->first()
            : (clone $q)->where('referencia', 'wa:'.$k?->wa_id)->latest('id')->first();
        if (!$aviso || !$k || $aviso->referencia !== 'wa:'.$k->wa_id) {
            return false;
        }
        $c = Cyber::find($aviso->cyber_id);
        if (!$c) {
            return false;
        }
        Reciclaje::usar($c);
        try {
            $aviso->update(['estado' => 'enviando']);
            $this->mandarTextos($aviso, $k, $this->textos($aviso->fecha, PerfilNegocio::actual()->aviso_incluir), $this->remitente($c, null));
        } finally {
            Reciclaje::usar(null);
        }

        return true;
    }

    /** Texto de la felicitación (SMS / copiar). */
    public static function textoCumple(string $nombre): string
    {
        $perfil = PerfilNegocio::actual();
        $t = trim((string) ($perfil->cumple_mensaje ?: str_replace('\n', "\n", PerfilNegocio::CUMPLE_MENSAJE)));

        return strtr($t, ['{nombre}' => explode(' ', trim($nombre))[0] ?: $nombre, '{nombre_completo}' => $nombre, '{negocio}' => (string) $perfil->nombre]);
    }

    /** Felicita a una persona por WhatsApp (una vez por año). */
    public function felicitar(Cyber $c, array $persona, ?User $u = null): array
    {
        $ref = $persona['tipo'].':'.$persona['id'];
        $hoy = self::ahora($c);
        $ya = Aviso::where('tipo', 'cumple')->where('referencia', $ref)->where('estado', 'enviado')->whereYear('fecha', $hoy->year)->exists();
        if ($ya) {
            return ['ok' => true, 'detalle' => 'Ya se le felicitó este año.'];
        }
        $aviso = Aviso::create(['tipo' => 'cumple', 'fecha' => $hoy->toDateString(), 'referencia' => $ref, 'nombre' => $persona['nombre'], 'telefono' => $persona['telefono'],
            'user_id' => $u?->id, 'canal' => 'whatsapp', 'estado' => 'pendiente']);
        try {
            if (!trim((string) $persona['telefono'])) {
                throw new RuntimeException('No tiene teléfono registrado.');
            }
            [$listo, $motivo] = self::estadoWhatsApp('rec_cumple');
            if (!$listo) {
                throw new RuntimeException($motivo);
            }
            $k = $this->wa->contactoDeNumero((string) $persona['telefono'], $this->codigoPais($c));
            $m = $this->wa->enviarPlantilla($k, Plantilla::delSistema('rec_cumple'), [
                1 => explode(' ', trim($persona['nombre']))[0] ?: $persona['nombre'],
                2 => (string) (PerfilNegocio::actual()->nombre ?: $c->nombre),
            ], $this->remitente($c, $u));
            $ok = $m->estado !== 'fallido';
            $aviso->update(['estado' => $ok ? 'enviado' : 'fallido', 'mensaje_id' => $m->id, 'detalle' => $ok ? null : $m->error]);

            return ['ok' => $ok, 'detalle' => $ok ? 'Felicitación enviada por WhatsApp.' : (string) $m->error];
        } catch (\Throwable $e) {
            $aviso->update(['estado' => 'fallido', 'detalle' => mb_substr($e->getMessage(), 0, 500)]);

            return ['ok' => false, 'detalle' => $e->getMessage()];
        }
    }

    /** Lo automático (cada 5 minutos): resumen de la tarde y felicitaciones del día. */
    public function automaticos(): array
    {
        $hechos = [];
        foreach (Reciclaje::negocios() as $c) {
            Reciclaje::usar($c);
            try {
                $perfil = PerfilNegocio::first();
                if (!$perfil) {
                    continue;
                }
                $ahora = self::ahora($c);
                $mods = Reciclaje::habilitados($c);
                if (in_array('rec_avisos', $mods, true) && $perfil->aviso_activo && $ahora->format('H:i') >= $perfil->aviso_hora
                    && (!$perfil->aviso_ultimo || $perfil->aviso_ultimo->toDateString() !== $ahora->toDateString())) {
                    $perfil->update(['aviso_ultimo' => $ahora->toDateString()]); // primero, para no repetir si algo tarda
                    try {
                        $r = $this->enviarResumen($c, $ahora->copy()->startOfDay(), null, true);
                        $hechos[] = $c->nombre.': resumen ('.collect($r)->where('ok', true)->count().'/'.count($r).')';
                    } catch (\Throwable $e) {
                        $hechos[] = $c->nombre.': resumen sin enviar ('.$e->getMessage().')';
                    }
                }
                if (in_array('rec_cumpleanos', $mods, true) && $perfil->cumple_activo && $ahora->format('H:i') >= $perfil->cumple_hora
                    && (!$perfil->cumple_ultimo || $perfil->cumple_ultimo->toDateString() !== $ahora->toDateString())) {
                    $perfil->update(['cumple_ultimo' => $ahora->toDateString()]);
                    foreach ($this->resumen->cumpleanosDe($ahora) as $p) {
                        $r = $this->felicitar($c, $p);
                        $hechos[] = $c->nombre.': cumpleaños de '.$p['nombre'].' ('.$r['detalle'].')';
                    }
                }
            } finally {
                Reciclaje::usar(null);
            }
        }

        return $hechos;
    }
}
