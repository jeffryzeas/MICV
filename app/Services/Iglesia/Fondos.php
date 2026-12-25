<?php

namespace App\Services\Iglesia;

use App\Models\Iglesia\Movimiento;
use App\Models\Iglesia\Perfil;
use App\Support\Iglesia;
use Illuminate\Validation\ValidationException;

/**
 * Cuánto dinero hay y de quién es. El diezmo es del pastor; la iglesia gasta de ofrendas y donaciones en dinero;
 * cada directiva y cada recaudo llevan lo suyo aparte. Las donaciones materiales nunca suman.
 */
class Fondos
{
    /** A qué fondo pertenece un movimiento. */
    public static function de(array $d): string
    {
        return match (true) {
            $d['tipo'] === 'material' => 'material',
            in_array($d['tipo'], ['diezmo', 'entrega_pastor'], true) => 'pastor',
            in_array($d['tipo'], ['presbiterio', 'saldo_inicial'], true) && ($d['fondo'] ?? '') === 'pastor' => 'pastor',
            filled($d['recaudo_id'] ?? null) => 'recaudo',
            filled($d['directiva_id'] ?? null) => 'directiva',
            default => 'iglesia',
        };
    }

    private static function suma($q)
    {
        return $q->selectRaw('SUM(CASE WHEN salida = 1 THEN -monto ELSE monto END) t');
    }

    /** Dinero disponible en un fondo exacto (una moneda, una iglesia o campo). */
    public static function disponible(string $moneda, string $fondo, ?int $campo, ?int $directiva = null, ?int $recaudo = null): float
    {
        $q = Movimiento::withoutGlobalScopes()->where('cyber_id', Iglesia::negocioId())->vigentes()->where('moneda', $moneda)->where('fondo', $fondo);
        $campo ? $q->where('campo_id', $campo) : $q->whereNull('campo_id');
        $fondo === 'directiva' && $q->where('directiva_id', $directiva);
        $fondo === 'recaudo' && $q->where('recaudo_id', $recaudo);

        return round((float) self::suma($q)->value('t'), 2);
    }

    /** Nadie gasta lo que no hay. Se llama dentro de la transacción: la fila del perfil hace de candado. */
    public static function exigir(array $d, string $campoError = 'monto'): void
    {
        Perfil::where('cyber_id', Iglesia::negocioId())->lockForUpdate()->first();
        $hay = self::disponible($d['moneda'], $d['fondo'], $d['campo_id'] ?? null, $d['directiva_id'] ?? null, $d['recaudo_id'] ?? null);
        if (round((float) $d['monto'], 2) > $hay) {
            throw ValidationException::withMessages([$campoError => 'Ese fondo tiene '.Hoja::dinero(max(0, $hay), $d['moneda']).'. Si ya había dinero antes de usar el sistema, anótelo primero como «Saldo inicial».']);
        }
    }

    /**
     * Resumen de fondos que ve el usuario, por moneda.
     *
     * @return array<string, array{iglesia: float, pastor: float, directiva: float, recaudo: float}>
     */
    public static function resumen($campo = null): array
    {
        $r = [];
        foreach (self::suma(Movimiento::vigentes()->delCampo($campo)->where('fondo', '!=', 'material')->select('moneda', 'fondo')->groupBy('moneda', 'fondo'))->toBase()->get() as $f) {
            $r[$f->moneda] ??= ['iglesia' => 0.0, 'pastor' => 0.0, 'directiva' => 0.0, 'recaudo' => 0.0];
            $r[$f->moneda][$f->fondo] = (float) $f->t;
        }

        return $r ?: [Iglesia::perfil()->moneda => ['iglesia' => 0.0, 'pastor' => 0.0, 'directiva' => 0.0, 'recaudo' => 0.0]];
    }

    /** «Mil doscientos córdobas con 50/100», para los recibos. */
    public static function enLetras(float $n, string $moneda): string
    {
        $nombres = ['NIO' => ['córdoba', 'córdobas'], 'CRC' => ['colón', 'colones'], 'USD' => ['dólar', 'dólares'], 'HNL' => ['lempira', 'lempiras'], 'GTQ' => ['quetzal', 'quetzales'], 'MXN' => ['peso', 'pesos'], 'EUR' => ['euro', 'euros'], 'PAB' => ['balboa', 'balboas']];
        $n = round($n, 2);
        $e = (int) floor($n);
        $c = (int) round(($n - $e) * 100);
        $t = self::entero($e);
        $de = $e >= 1000000 && $e % 1000000 === 0 ? ' de' : '';
        $mon = $nombres[$moneda] ?? [$moneda, $moneda];

        return mb_strtoupper(mb_substr($t, 0, 1)).mb_substr($t, 1).$de.' '.$mon[$e === 1 ? 0 : 1].' con '.str_pad((string) $c, 2, '0', STR_PAD_LEFT).'/100';
    }

    /** Entero en letras, apocopado (un, veintiún) porque siempre va antes de la moneda. */
    private static function entero(int $n): string
    {
        $u = ['cero', 'un', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez', 'once', 'doce', 'trece', 'catorce', 'quince', 'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve',
            'veinte', 'veintiún', 'veintidós', 'veintitrés', 'veinticuatro', 'veinticinco', 'veintiséis', 'veintisiete', 'veintiocho', 'veintinueve'];
        $d = [3 => 'treinta', 'cuarenta', 'cincuenta', 'sesenta', 'setenta', 'ochenta', 'noventa'];
        $c = [1 => 'ciento', 'doscientos', 'trescientos', 'cuatrocientos', 'quinientos', 'seiscientos', 'setecientos', 'ochocientos', 'novecientos'];

        return match (true) {
            $n < 30 => $u[$n],
            $n < 100 => $d[intdiv($n, 10)].($n % 10 ? ' y '.$u[$n % 10] : ''),
            $n === 100 => 'cien',
            $n < 1000 => $c[intdiv($n, 100)].($n % 100 ? ' '.self::entero($n % 100) : ''),
            $n < 1000000 => (intdiv($n, 1000) === 1 ? 'mil' : self::entero(intdiv($n, 1000)).' mil').($n % 1000 ? ' '.self::entero($n % 1000) : ''),
            default => (intdiv($n, 1000000) === 1 ? 'un millón' : self::entero(intdiv($n, 1000000)).' millones').($n % 1000000 ? ' '.self::entero($n % 1000000) : ''),
        };
    }
}
