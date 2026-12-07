<?php

namespace App\Models\Pos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosDevolucionItem extends Model
{
    protected $table = 'pos_devolucion_items';

    public $timestamps = false;

    protected $fillable = ['devolucion_id', 'venta_item_id', 'producto_id', 'descripcion', 'cantidad', 'precio', 'impuesto', 'total', 'costo', 'repone'];

    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3', 'precio' => 'decimal:2', 'impuesto' => 'decimal:2', 'total' => 'decimal:2', 'costo' => 'decimal:2', 'repone' => 'boolean'];
    }

    public function ventaItem(): BelongsTo { return $this->belongsTo(PosVentaItem::class, 'venta_item_id'); }
}
