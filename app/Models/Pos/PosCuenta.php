<?php

namespace App\Models\Pos;

use App\Models\Cliente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cuenta por cobrar de un cliente (crédito / fiado). Saldo positivo = debe; negativo = saldo a favor. */
class PosCuenta extends Model
{
    protected $table = 'pos_cuentas';

    protected $fillable = ['cyber_id', 'cliente_id', 'saldo', 'limite', 'activo', 'notas'];

    protected function casts(): array
    {
        return ['saldo' => 'decimal:2', 'limite' => 'decimal:2', 'activo' => 'boolean'];
    }

    public function cliente(): BelongsTo { return $this->belongsTo(Cliente::class); }
    public function movimientos(): HasMany { return $this->hasMany(PosCuentaMovimiento::class, 'cuenta_id'); }

    /** Cuánto más puede comprar a crédito. Null = sin límite. */
    public function disponible(): ?float
    {
        return $this->limite === null ? null : max(0, round((float) $this->limite - (float) $this->saldo, 2));
    }
}
