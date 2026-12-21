<?php

namespace App\Models\Pos;

use App\Models\Cyber;
use App\Support\PosPaises;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Configuración del punto de venta de cada Cyber: moneda, impuesto, datos del negocio y comprobante. */
class PosConfig extends Model
{
    protected $table = 'pos_config';

    protected $fillable = [
        'cyber_id', 'pais', 'moneda', 'simbolo', 'decimales', 'locale', 'impuesto_nombre', 'impuesto_tasa', 'usa_impuesto', 'precios_con_impuesto',
        'nombre_comercial', 'razon_social', 'id_fiscal_tipo', 'id_fiscal', 'telefono', 'whatsapp', 'correo', 'direccion',
        'pie_tiquete', 'aviso_fiscal', 'ancho_tiquete', 'prefijo', 'siguiente_numero', 'metodos',
        'catalogo_activo', 'catalogo_slug', 'catalogo_mensaje', 'catalogo_existencias', 'prefijo_nota', 'siguiente_nota', 'siguiente_recibo', 'credito_activo', 'credito_limite', 'usd_activo', 'tasa_usd', 'tasa_usd_en',
    ];

    protected function casts(): array
    {
        return ['decimales' => 'integer', 'impuesto_tasa' => 'decimal:2', 'usa_impuesto' => 'boolean', 'precios_con_impuesto' => 'boolean', 'metodos' => 'array', 'siguiente_numero' => 'integer', 'ancho_tiquete' => 'integer',
            'siguiente_nota' => 'integer', 'siguiente_recibo' => 'integer', 'credito_activo' => 'boolean', 'catalogo_activo' => 'boolean', 'catalogo_existencias' => 'boolean', 'credito_limite' => 'decimal:2',
            'usd_activo' => 'boolean', 'tasa_usd' => 'decimal:4', 'tasa_usd_en' => 'datetime'];
    }

    public function cyber(): BelongsTo
    {
        return $this->belongsTo(Cyber::class);
    }

    /** La configuración del Cyber; la primera vez se arma con los valores de su país. */
    public static function para(Cyber $cyber): self
    {
        $cfg = static::firstWhere('cyber_id', $cyber->id);
        if ($cfg) {
            return $cfg;
        }
        $pais = $cyber->pais ?: \App\Models\Cliente::query()->whereHas('cybers', fn ($q) => $q->where('cybers.id', $cyber->id))
            ->selectRaw('pais, count(*) as n')->groupBy('pais')->orderByDesc('n')->value('pais') ?: 'NI';
        $d = PosPaises::de($pais);
        return static::create($d + [
            'cyber_id' => $cyber->id,
            'nombre_comercial' => $cyber->nombre,
            'telefono' => $cyber->telefono,
            'correo' => $cyber->correo,
            'direccion' => $cyber->direccion,
            'pie_tiquete' => '¡Gracias por su compra!',
            'aviso_fiscal' => PosPaises::AVISO_FISCAL,
            'precios_con_impuesto' => true,
            'ancho_tiquete' => 80,
            'prefijo' => '',
            'siguiente_numero' => 1,
        ])->fresh();
    }

    /** Monto con el símbolo y los separadores del país. */
    public function dinero($monto): string
    {
        $monto = (float) $monto;
        $dec = (int) $this->decimales;
        if (class_exists(\NumberFormatter::class)) {
            $f = new \NumberFormatter($this->locale ?: 'es', \NumberFormatter::DECIMAL);
            $f->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $dec);
            $f->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $dec);
            $txt = $f->format(abs($monto));
        } else {
            $txt = number_format(abs($monto), $dec, '.', ',');
        }
        return ($monto < 0 ? '-' : '') . $this->simbolo . $txt;
    }

    /** ¿Se cobra también en dólares? (siempre que la moneda local no sea el dólar). */
    public function aceptaDolares(): bool
    {
        return $this->moneda !== 'USD' && $this->usd_activo !== false;
    }

    /** Tasa lista para cobrar (moneda local por 1 US$), o null si falta ponerla. */
    public function tasaDolar(): ?float
    {
        return $this->aceptaDolares() && (float) $this->tasa_usd > 0 ? (float) $this->tasa_usd : null;
    }

    /** «US$12.50». */
    public static function dolares($monto): string
    {
        return ($monto < 0 ? '-' : '').'US$'.number_format(abs((float) $monto), 2, '.', ',');
    }

    /** Tasa con el símbolo local y los decimales que hagan falta (₡505 o ₡36.62). */
    public function tasaTxt(?float $tasa = null): string
    {
        $t = $tasa ?? (float) $this->tasa_usd;
        $dec = abs($t - round($t)) < 0.00005 ? 0 : (abs($t * 100 - round($t * 100)) < 0.005 ? 2 : 4);

        return $this->simbolo.number_format($t, $dec, '.', ',');
    }

    public function metodosActivos(): array
    {
        return array_values(array_filter($this->metodos ?: PosPaises::metodos(), fn ($m) => !empty($m['activo'])));
    }

    public function nombreMetodo(string $clave): string
    {
        if ($clave === 'credito') {
            return 'Crédito';
        }
        if ($clave === 'dolares') {
            return 'Dólares (US$)';
        }
        foreach ($this->metodos ?: PosPaises::metodos() as $m) {
            if ($m['clave'] === $clave) {
                return $m['nombre'];
            }
        }
        return ucfirst($clave);
    }

    /** Siguiente consecutivo (llamar dentro de una transacción). */
    public function tomarNumero(): array
    {
        $fila = static::whereKey($this->id)->lockForUpdate()->first();
        $ultimo = (int) PosVenta::where('cyber_id', $this->cyber_id)->max('consecutivo');
        $n = max((int) $fila->siguiente_numero, $ultimo + 1);
        $fila->update(['siguiente_numero' => $n + 1]);
        return [$n, ($this->prefijo ?? '') . str_pad((string) $n, 6, '0', STR_PAD_LEFT)];
    }

    /** Siguiente número de nota de crédito o de recibo de abono (llamar dentro de una transacción). */
    public function tomarDocumento(string $tipo): array
    {
        $campo = $tipo === 'nota' ? 'siguiente_nota' : 'siguiente_recibo';
        $prefijo = $tipo === 'nota' ? ($this->prefijo_nota ?: 'NC-') : 'RA-';
        $fila = static::whereKey($this->id)->lockForUpdate()->first();
        $n = max(1, (int) $fila->{$campo});
        $fila->update([$campo => $n + 1]);

        return [$n, $prefijo . str_pad((string) $n, 6, '0', STR_PAD_LEFT)];
    }

    /** ¿Este negocio trabaja con IVA? Si no, no se cobra ni se muestra en ningún lado. */
    public function usaImpuesto(): bool
    {
        return (bool) $this->usa_impuesto && (float) $this->impuesto_tasa > 0;
    }

    /** Tasa general que se aplica hoy (0 si no trabaja con IVA). */
    public function tasaVigente(): float
    {
        return $this->usaImpuesto() ? (float) $this->impuesto_tasa : 0.0;
    }

    /** ¿Los precios incluyen el impuesto? (sin IVA, el precio es el precio). */
    public function preciosIncluyen(): bool
    {
        return $this->usaImpuesto() && (bool) $this->precios_con_impuesto;
    }

    /** Lo que necesita el JavaScript de la caja para mostrar montos igual que el servidor. */
    public function paraJs(): array
    {
        return [
            'simbolo' => $this->simbolo, 'decimales' => (int) $this->decimales, 'locale' => $this->locale ?: 'es',
            'tasa' => $this->tasaVigente(), 'impuesto' => $this->impuesto_nombre, 'incluido' => $this->preciosIncluyen(), 'usa_impuesto' => $this->usaImpuesto(),
            'metodos' => $this->metodosActivos(), 'billetes' => PosPaises::denominaciones($this->moneda),
            'credito' => (bool) $this->credito_activo,
            'usd' => $this->aceptaDolares() ? ['tasa' => $this->tasaDolar(), 'billetes' => PosPaises::denominaciones('USD')] : null,
        ];
    }
}
