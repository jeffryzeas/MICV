<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Solvente extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_solventes';

    use Auditable;

    protected $guarded = [];
    protected $casts = [
        'fecha_inicio'    => 'date',
        'fecha_finalizado'=> 'date',
        'galones_total'   => 'decimal:2',
        'rinde_por_cubeta'=> 'decimal:2',
    ];

    public function consumos()
    {
        return $this->hasMany(SolventeConsumo::class)->orderBy('fecha');
    }

    public static function tipos(): array
    {
        return ['thinner' => 'Thinner', 'varsol' => 'Varsol'];
    }

    public static function propositos(): array
    {
        return ['lavar' => 'Lavar', 'pintar' => 'Pintar (diluir)'];
    }

    public static function codigoAutomatico(int $id): string
    {
        return 'EST-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    /** Rinde por cubeta por defecto según el tipo (lavado). */
    public static function rindeDefault(string $tipo): int
    {
        return $tipo === 'varsol' ? 100 : 30;
    }

    public function consumido(): float
    {
        return (float) $this->consumos()->sum('galones');
    }

    public function disponible(): float
    {
        return (float) $this->galones_total - $this->consumido();
    }

    public function estanonesLavados(): int
    {
        return (int) $this->consumos()->sum('estanones_lavados');
    }

    public function revisados(): int
    {
        return (int) $this->consumos()->sum('revisados');
    }

    /** Últimos estañones pendientes de lavar registrados. */
    public function pendientes(): int
    {
        $ult = $this->consumos()->whereNotNull('pendientes')->orderByDesc('fecha')->orderByDesc('id')->first();
        return (int) ($ult->pendientes ?? 0);
    }

    /** Texto del saldo al finalizar: faltante (lo normal) o sobrante. */
    public function textoSaldoFinal(): string
    {
        $saldo = $this->disponible();
        if ($saldo <= 0.001) {
            return '✅ Sin saldo: se consumió completo.';
        }
        $g = rtrim(rtrim(number_format($saldo, 2, '.', ''), '0'), '.');
        return ($this->saldo_tipo === 'sobrante')
            ? '➕ *Saldo sobrante:* ' . $g . ' galones'
            : '⚠️ *Saldo faltante:* ' . $g . ' galones';
    }

    /** Genera el texto del SMS listo para WhatsApp. */
    public function textoSms(): string
    {
        $l = [];
        $l[] = '📊 *CONSUMO: ' . mb_strtoupper($this->nombre) . '* 🛢️';
        $l[] = '📅 *Inicio: ' . optional($this->fecha_inicio)->format('d/m/Y') . '*';
        $l[] = '📜 *Historial de retiros:*';
        $l[] = '';

        $porFecha = $this->consumos()->get()->groupBy(fn ($c) => optional($c->fecha)->format('d/m'));
        foreach ($porFecha as $fecha => $items) {
            $l[] = '*' . $fecha . ':*';
            foreach ($items as $c) {
                $g = rtrim(rtrim(number_format($c->galones, 2, '.', ''), '0'), '.');
                if ((float) $c->galones == 0.0) {
                    $extra = $c->estanones_lavados ? ' · ' . (int) $c->estanones_lavados . ' estañones lavados' : '';
                    $l[] = '👤 ' . ($c->persona ?? '—') . ': 0 galones (solvente sobrante)' . $extra;
                } else {
                    $l[] = '👤 ' . ($c->persona ?? '—') . ': ' . $g . ' galones';
                }
            }
        }

        $total = rtrim(rtrim(number_format($this->consumido(), 2, '.', ''), '0'), '.');
        $disp  = rtrim(rtrim(number_format($this->disponible(), 2, '.', ''), '0'), '.');

        $l[] = '';
        $l[] = '📈 *Resumen:*';
        $l[] = '• *Total :* ' . $total . ' galones ';
        $l[] = '• *Total General Consumido:* ' . $total . ' galones 📉';
        $l[] = '• *Disponibilidad Actual:* ' . $disp . ' galones ' . ($this->disponible() <= 0 ? '⛔' : '✅');

        if ($this->estado === 'finalizado') {
            $l[] = '';
            $l[] = '🏁 *ESTAÑÓN FINALIZADO*';
            $l[] = $this->textoSaldoFinal();
        }

        return implode("\n", $l);
    }
}
