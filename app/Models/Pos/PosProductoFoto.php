<?php

namespace App\Models\Pos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto adicional de un producto (galería). */
class PosProductoFoto extends Model
{
    protected $table = 'pos_producto_fotos';
    protected $fillable = ['producto_id', 'ruta', 'orden'];

    public function producto(): BelongsTo { return $this->belongsTo(PosProducto::class, 'producto_id'); }

    public function url(): string
    {
        return route('pos.productos.galeria', ['producto' => $this->producto_id, 'foto' => $this->id, 'v' => substr(sha1($this->ruta), 0, 12)]);
    }
}
