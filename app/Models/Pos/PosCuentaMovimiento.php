<?php

namespace App\Models\Pos;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosCuentaMovimiento extends Model
{
    protected $table = 'pos_cuenta_movimientos';

    protected $fillable = ['cuenta_id', 'cyber_id', 'tipo', 'monto', 'saldo', 'venta_id', 'devolucion_id', 'caja_id', 'user_id',
        'metodo', 'numero', 'referencia', 'notas', 'clave_operacion'];

    protected function casts(): array
    {
        return ['monto' => 'decimal:2', 'saldo' => 'decimal:2'];
    }

    public const NOMBRES = ['cargo' => 'Compra a crédito', 'abono' => 'Abono', 'nota_credito' => 'Devolución', 'anulacion' => 'Venta anulada', 'ajuste' => 'Ajuste'];

    public function cuenta(): BelongsTo { return $this->belongsTo(PosCuenta::class, 'cuenta_id'); }
    public function venta(): BelongsTo { return $this->belongsTo(PosVenta::class, 'venta_id'); }
    public function devolucion(): BelongsTo { return $this->belongsTo(PosDevolucion::class, 'devolucion_id'); }
    public function usuario(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }

    public function nombre(): string
    {
        return self::NOMBRES[$this->tipo] ?? ucfirst($this->tipo);
    }
}
