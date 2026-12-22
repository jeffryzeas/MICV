<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\CumpleFelicitacion;
use App\Models\User;
use App\Models\WhatsApp\Contacto;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Plantilla;
use App\Services\WhatsApp\Mensajeria;
use App\Support\DestinosCv;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cumpleaños de las personas de los CV (fecha de nacimiento de la ficha).
 * Felicitación por WhatsApp con la plantilla «micv_cumpleanos» (cuenta de MiCV) o texto para copiar y mandar como SMS.
 */
class Cumpleanos
{
    public const MENSAJE = "🎉 ¡Feliz cumpleaños, {nombre}! 🎂\nDe parte de {negocio} le deseamos un día lleno de alegría, salud y bendiciones. ¡Que cumpla muchos más!";

    public function __construct(private Mensajeria $wa)
    {
    }

    /** Hora de Costa Rica. */
    public static function ahora(): Carbon
    {
        return now('America/Costa_Rica');
    }

    /** ¿Se puede felicitar por WhatsApp? [listo, motivo] */
    public static function estadoWhatsApp(): array
    {
        try {
            if (!Cuenta::actual()->conectada()) {
                return [false, 'WhatsApp no está vinculado (módulo WhatsApp).'];
            }
        } catch (\Throwable) {
            return [false, 'WhatsApp no está configurado.'];
        }
        $p = Plantilla::where('nombre', Plantilla::SISTEMA['cumple'])->orderByRaw("CASE WHEN idioma = 'es' THEN 0 ELSE 1 END")->first();
        if (!$p) {
            return [false, 'Falta crear la plantilla de cumpleaños en Meta.'];
        }
        if (!$p->aprobada()) {
            return [false, 'La plantilla de cumpleaños está '.($p->estado === 'REJECTED' ? 'rechazada por Meta' : 'en revisión en Meta').'.'];
        }

        return [true, 'Listo para felicitar por WhatsApp.'];
    }

    /** Nombre que firma la felicitación: el negocio (cyber) o MiCV. */
    public static function firma(?User $u = null): string
    {
        if ($u && !$u->esAdmin() && $u->cyber) {
            return (string) $u->cyber->nombre;
        }

        return (string) (Configuracion::actual()->nombre_negocio ?: config('app.name', 'Mi CV'));
    }

    public static function primerNombre(Cliente $c): string
    {
        return Str::title(mb_strtolower(trim((string) $c->primer_nombre))) ?: $c->nombreCorto();
    }

    /** Texto para SMS / copiar. */
    public static function texto(Cliente $c, ?User $u = null): string
    {
        $t = trim((string) (Configuracion::actual()->cumple_mensaje ?: self::MENSAJE));

        return strtr($t, ['{nombre}' => self::primerNombre($c), '{nombre_completo}' => Str::title(mb_strtolower($c->nombreCompleto())), '{negocio}' => self::firma($u)]);
    }

    /** ¿Cumple años ese día? (el 29 de febrero se celebra el 28 en años no bisiestos). */
    public static function cumpleEl(Carbon $nac, Carbon $dia): bool
    {
        return $nac->format('m-d') === $dia->format('m-d')
            || ($nac->format('m-d') === '02-29' && !$dia->isLeapYear() && $dia->format('m-d') === '02-28');
    }

    /** Próximo cumpleaños desde $hoy (incluido). */
    public static function proximo(Carbon $nac, Carbon $hoy): Carbon
    {
        $hoy = $hoy->copy()->startOfDay();
        $f = fn (int $anio) => ($nac->format('m-d') === '02-29' && !Carbon::create($anio)->isLeapYear())
            ? Carbon::create($anio, 2, 28, 0, 0, 0, $hoy->tz) : Carbon::create($anio, (int) $nac->format('n'), (int) $nac->format('j'), 0, 0, 0, $hoy->tz);
        $p = $f($hoy->year);

        return $p->lt($hoy) ? $f($hoy->year + 1) : $p;
    }

    /** Personas de los CV que ve el usuario, con su próximo cumpleaños. */
    public function personas(User $u, ?Carbon $hoy = null): Collection
    {
        $hoy = ($hoy ?? self::ahora())->copy()->startOfDay();
        $felicitados = CumpleFelicitacion::where('anio', $hoy->year)->where('estado', 'enviado')->pluck('cliente_id')->flip();

        return Cliente::personas()->visiblesPara($u)->with('usuario')->whereNotNull('fecha_nacimiento')->where('activo', true)->get()
            ->map(function (Cliente $c) use ($hoy, $felicitados, $u) {
                $prox = self::proximo($c->fecha_nacimiento, $hoy);
                $wa = DestinosCv::whatsapp($u, $c);

                return (object) [
                    'cliente' => $c, 'nombre' => Str::title(mb_strtolower($c->nombreCompleto())), 'nacimiento' => $c->fecha_nacimiento,
                    'proximo' => $prox, 'dias' => (int) $hoy->diffInDays($prox), 'cumple' => $prox->year - $c->fecha_nacimiento->year,
                    'telefono' => DestinosCv::bonito($wa), 'felicitado' => $felicitados->has($c->id), 'texto' => self::texto($c, $u),
                ];
            })->sortBy([['dias', 'asc'], ['nombre', 'asc']])->values();
    }

    /** Felicita a una persona por WhatsApp (una vez por año). [ok, detalle] */
    public function felicitar(Cliente $c, ?User $u = null): array
    {
        $hoy = self::ahora();
        if (CumpleFelicitacion::where('cliente_id', $c->id)->where('anio', $hoy->year)->where('estado', 'enviado')->exists()) {
            return [true, 'Ya se le felicitó este año.'];
        }
        $remitente = $u ?? User::where('rol', 'admin')->orderBy('id')->firstOrFail();
        $wa = DestinosCv::whatsapp($remitente, $c);
        $f = CumpleFelicitacion::create(['cliente_id' => $c->id, 'anio' => $hoy->year, 'telefono' => $wa, 'canal' => 'whatsapp', 'estado' => 'pendiente', 'user_id' => $u?->id]);
        try {
            if (!$wa) {
                throw new RuntimeException('No tiene número de teléfono en su ficha.');
            }
            [$listo, $motivo] = self::estadoWhatsApp();
            if (!$listo) {
                throw new RuntimeException($motivo);
            }
            $k = Contacto::firstOrCreate(['wa_id' => $wa]);
            if (!$k->cliente_id) {
                $k->update(['cliente_id' => $c->id]);
            }
            $m = $this->wa->enviarPlantilla($k, Plantilla::delSistema('cumple'), [1 => self::primerNombre($c), 2 => self::firma()], $remitente);
            $ok = $m->estado !== 'fallido';
            $f->update(['estado' => $ok ? 'enviado' : 'fallido', 'mensaje_id' => $m->id, 'detalle' => $ok ? null : $m->error]);

            return [$ok, $ok ? 'Felicitación enviada por WhatsApp.' : (string) $m->error];
        } catch (\Throwable $e) {
            $f->update(['estado' => 'fallido', 'detalle' => mb_substr($e->getMessage(), 0, 500)]);

            return [false, $e->getMessage()];
        }
    }

    /** Felicitación automática (cada 5 minutos revisa la hora; sale una vez por día). */
    public function automaticos(): array
    {
        $conf = Configuracion::actual();
        $ahora = self::ahora();
        if (!$conf->cumple_activo || $ahora->format('H:i') < ($conf->cumple_hora ?: '08:00')
            || $conf->cumple_ultimo?->toDateString() === $ahora->toDateString()) {
            return [];
        }
        $conf->update(['cumple_ultimo' => $ahora->toDateString()]); // primero, para no repetir si algo tarda
        $hechos = [];
        Cliente::personas()->whereNotNull('fecha_nacimiento')->where('activo', true)->with('usuario')
            ->where(function ($q) use ($ahora) {
                $q->where(fn ($w) => $w->whereMonth('fecha_nacimiento', $ahora->month)->whereDay('fecha_nacimiento', $ahora->day));
                if (!$ahora->isLeapYear() && $ahora->format('m-d') === '02-28') {
                    $q->orWhere(fn ($w) => $w->whereMonth('fecha_nacimiento', 2)->whereDay('fecha_nacimiento', 29));
                }
            })
            ->each(function (Cliente $c) use (&$hechos) {
                [, $detalle] = $this->felicitar($c);
                $hechos[] = $c->nombreCompleto().': '.$detalle;
            });

        return $hechos;
    }
}
