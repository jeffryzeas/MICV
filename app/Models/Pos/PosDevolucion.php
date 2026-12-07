<?php

namespace App\Models\Pos;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Devolución parcial o total de una venta, con su nota de crédito. */
class PosDevolucion extends Model
{
    protected $table = 'pos_devoluciones';

    protected $fillable = ['cyber_id', 'venta_id', 'caja_id', 'user_id', 'cliente_id', 'clave_operacion', 'consecutivo', 'numero',
        'subtotal', 'impuesto', 'total', 'costo_total', 'reembolso', 'metodo', 'motivo'];

    protected function casts(): array
    {
        return ['subtotal' => 'decimal:2', 'impuesto' => 'decimal:2', 'total' => 'decimal:2', 'costo_total' => 'decimal:2'];
    }

    public function items(): HasMany { return $this->hasMany(PosDevolucionItem::class, 'devolucion_id'); }
    public function venta(): BelongsTo { return $this->belongsTo(PosVenta::class, 'venta_id'); }
    public function usuario(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
    public function cliente(): BelongsTo { return $this->belongsTo(Cliente::class); }

    public function formaReembolso(PosConfig $cfg): string
    {
        return match ($this->reembolso) {
            'efectivo' => 'Efectivo de la caja',
            'saldo' => 'Saldo a favor en la cuenta del cliente',
            default => 'Reintegro por ' . $cfg->nombreMetodo((string) $this->metodo),
        };
    }
}
