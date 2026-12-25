<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Movimiento extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    /** Dinero que entra. */
    public const INGRESOS = ['diezmo' => 'Diezmo', 'ofrenda' => 'Ofrenda', 'ofrenda_especial' => 'Ofrenda especial', 'donacion' => 'Donación en dinero', 'venta' => 'Ganancia de ventas', 'colaboracion' => 'Colaboración', 'primicia' => 'Primicia',
        'pro_templo' => 'Pro templo', 'misiones' => 'Misiones', 'actividad' => 'Actividad', 'recaudo' => 'Aporte a recaudo', 'otro' => 'Otro ingreso', 'saldo_inicial' => 'Saldo inicial'];

    /** Dinero que sale. */
    public const SALIDAS = ['gasto' => 'Compra o gasto', 'entrega_pastor' => 'Entrega del diezmo al pastor', 'presbiterio' => 'Envío al presbiterio'];

    public const TIPOS = self::INGRESOS + self::SALIDAS + ['material' => 'Donación material', 'traslado' => 'Traslado entre fondos'];

    /** No son dinero nuevo ni gasto: no entran en los totales del período. */
    public const SIN_TOTAL = ['saldo_inicial', 'traslado', 'material'];

    /** Fondos: el diezmo es del pastor y nunca se mezcla con lo que la iglesia puede gastar. */
    public const FONDOS = ['iglesia' => 'Fondo de la iglesia', 'pastor' => 'Diezmos (para el pastor)', 'directiva' => 'Fondo de directiva', 'recaudo' => 'Recaudo', 'material' => 'Donación material'];

    public const CATEGORIAS = ['mobiliario' => 'Muebles y equipo', 'materiales' => 'Materiales y construcción', 'servicios' => 'Luz, agua, internet', 'limpieza' => 'Limpieza', 'alimentos' => 'Alimentos', 'ayuda' => 'Ayuda social', 'transporte' => 'Transporte', 'reparacion' => 'Reparaciones', 'evangelismo' => 'Campañas y evangelismo', 'ofrenda' => 'Ofrenda a predicador', 'otro' => 'Otros'];

    public const METODOS = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'deposito' => 'Depósito', 'billetera' => 'Billetera móvil', 'tarjeta' => 'Tarjeta', 'cheque' => 'Cheque'];

    protected $table = 'igl_movimientos';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fecha' => 'date', 'monto' => 'decimal:2', 'salida' => 'boolean', 'anulado_en' => 'datetime', 'detalle' => 'array'];

    public function miembro()
    {
        return $this->belongsTo(Miembro::class)->withTrashed();
    }

    public function directiva()
    {
        return $this->belongsTo(Directiva::class);
    }

    public function recaudo()
    {
        return $this->belongsTo(Recaudo::class);
    }

    public function autor()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function scopeVigentes($q)
    {
        return $q->whereNull('anulado_en');
    }

    public function esMaterial(): bool
    {
        return $this->tipo === 'material';
    }

    /** ingresos | gastos | entregas | materiales: la lista en la que aparece. */
    public function clase(): string
    {
        return match (true) {
            $this->tipo === 'material' => 'materiales',
            $this->tipo === 'gasto' => 'gastos',
            $this->salida && $this->tipo !== 'traslado' => 'entregas',
            default => 'ingresos',
        };
    }

    public function fondoLegible(): string
    {
        return match ($this->fondo) {
            'directiva' => 'Fondo de '.($this->directiva?->nombre ?? 'directiva'),
            'recaudo' => 'Recaudo: '.($this->recaudo?->nombre ?? ''),
            default => self::FONDOS[$this->fondo] ?? '',
        };
    }

    public function quien(): string
    {
        return $this->miembro?->nombreCompleto() ?: ($this->nombre ?: ($this->salida ? '—' : 'Congregación'));
    }
}
