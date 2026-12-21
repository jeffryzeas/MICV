<?php

namespace App\Services\Reciclaje;

use App\Models\Cyber;
use App\Models\Reciclaje\Aviso;
use App\Models\Reciclaje\PerfilNegocio;
use App\Models\Reciclaje\Personal;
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
        if (!self::destinos()) {
            throw new RuntimeException('No hay a quién enviarlo: ponga el teléfono del Gerente General en «Personal y firmantes» o elija quién lo recibe.');
        }
        if ($automatico && !$perfil->aviso_sin_movimiento && !$this->resumen->datos($fecha)['hay_movimiento']) {
            return [['nombre' => '—', 'ok' => true, 'detalle' => 'Sin movimientos: no se envió.']];
        }
        $textos = $this->textos($fecha, $perfil->aviso_incluir);
        if (!$textos) {
            throw new RuntimeException('No hay mensajes para enviar (revise qué mensajes incluir).');
        }

        return $this->enviarTextos($c, $fecha, $textos, $u, null, false);
    }

    /** Personal activo con teléfono (Gerente General y supervisores primero). */
    public static function personal(): array
    {
        $orden = ['gerente' => 0, 'supervisor' => 1, 'responsable_proceso' => 2];

        return Personal::where('activo', true)->whereNotNull('telefono')->where('telefono', '!=', '')->get()
            ->map(fn (Personal $p) => ['personal_id' => $p->id, 'nombre' => (string) $p->nombre, 'telefono' => trim((string) $p->telefono),
                'cargo' => $p->cargosTexto(), 'jefe' => $p->tieneCargo('gerente'),
                'orden' => min(array_map(fn ($c) => $orden[$c] ?? 9, $p->cargos() ?: ['-']))])
            ->sortBy([['orden', 'asc'], ['nombre', 'asc']])->values()->all();
    }

    /**
     * Quién recibe el reporte diario: el personal elegido (con el teléfono que tenga hoy en Personal) y números extra.
     * Si no se eligió a nadie, el Gerente General.
     */
    public static function destinos(): array
    {
        $per = collect(self::personal())->keyBy('personal_id');
        $conf = (array) PerfilNegocio::actual()->aviso_destinos;
        $out = [];
        foreach ($conf as $x) {
            if (!empty($x['personal_id'])) {
                if ($p = $per->get((int) $x['personal_id'])) {
                    $out[] = ['nombre' => $p['nombre'], 'telefono' => $p['telefono']];
                }
            } elseif (trim((string) ($x['telefono'] ?? '')) !== '') {
                $out[] = ['nombre' => trim((string) ($x['nombre'] ?? '')), 'telefono' => trim((string) $x['telefono'])];
            }
        }
        if (!$conf) {
            $out = $per->where('jefe', true)->map(fn ($p) => ['nombre' => $p['nombre'], 'telefono' => $p['telefono']])->values()->all();
        }

        return $out;
    }

    /**
     * Manda textos (tal cual) por WhatsApp a $destinos ([nombre, telefono]) o, si es null, a los del reporte diario.
     * Si la persona no escribió en 24 h, primero va la plantilla con «Ver mensajes» y los textos salen al tocarlo.
     *
     * @return array<int, array{nombre:string, ok:bool, detalle:string}>
     */
    public function enviarTextos(Cyber $c, Carbon $fecha, array $textos, ?User $u = null, ?array $destinos = null, bool $guardarTextos = true): array
    {
        $perfil = PerfilNegocio::actual();
        $destinos ??= self::destinos();
        if (!$destinos) {
            throw new RuntimeException('No hay a quién enviarlo: ponga el teléfono del Gerente General en «Personal y firmantes».');
        }
        $textos = array_values(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 4096), $textos)));
        if (!$textos) {
            throw new RuntimeException('El mensaje está vacío.');
        }
        $res = [];
        foreach ($destinos as $x) {
            $nom = trim((string) ($x['nombre'] ?? '')) ?: 'Jefe';
            $aviso = Aviso::create(['tipo' => 'resumen', 'fecha' => $fecha->toDateString(), 'nombre' => $nom, 'telefono' => $x['telefono'], 'user_id' => $u?->id,
                'canal' => 'whatsapp', 'estado' => 'pendiente', 'textos' => $guardarTextos ? $textos : null]);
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
                // Avisos de hace más de 3 días que seguían esperando quedan vencidos (los recientes salen todos juntos al tocar el botón).
                Aviso::where('tipo', 'resumen')->where('referencia', 'wa:'.$k->wa_id)->where('estado', 'esperando')->where('created_at', '<', now()->subDays(3))->update(['estado' => 'vencido']);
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
            // Todo lo que esperaba a esa persona en esa recicladora, en orden (reporte del día y mensajes mandados desde «Mensajes / SMS»).
            $pendientes = (clone $q)->where('cyber_id', $c->id)->where('referencia', $aviso->referencia)->orderBy('id')->get();
            foreach ($pendientes as $a) {
                $a->update(['estado' => 'enviando']);
                $this->mandarTextos($a, $k, $a->textos ?: $this->textos($a->fecha, PerfilNegocio::actual()->aviso_incluir), $this->remitente($c, null));
            }
        } finally {
            Reciclaje::usar(null);
        }

        return true;
    }

    /** Lo automático (cada 5 minutos): el reporte de la tarde. */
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
            } finally {
                Reciclaje::usar(null);
            }
        }

        return $hechos;
    }
}
