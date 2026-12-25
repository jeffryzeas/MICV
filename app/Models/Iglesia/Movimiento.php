<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Movimiento extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    public const TIPOS = ['diezmo' => 'Diezmo', 'ofrenda' => 'Ofrenda', 'donacion' => 'Donación', 'primicia' => 'Primicia', 'pro_templo' => 'Pro templo', 'misiones' => 'Misiones', 'actividad' => 'Actividad', 'otro' => 'Otro ingreso', 'gasto' => 'Gasto'];

    public const METODOS = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'deposito' => 'Depósito', 'billetera' => 'Billetera móvil', 'tarjeta' => 'Tarjeta', 'cheque' => 'Cheque', 'especie' => 'En especie'];

    protected $table = 'igl_movimientos';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fecha' => 'date', 'monto' => 'decimal:2', 'salida' => 'boolean', 'anulado_en' => 'datetime'];

    public function miembro()
    {
        return $this->belongsTo(Miembro::class)->withTrashed();
    }

    public function directiva()
    {
        return $this->belongsTo(Directiva::class);
    }

    public function autor()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function scopeVigentes($q)
    {
        return $q->whereNull('anulado_en');
    }

    public function quien(): string
    {
        return $this->miembro?->nombreCompleto() ?: ($this->nombre ?: ($this->salida ? '—' : 'Anónimo / congregación'));
    }
}
