<?php

namespace App\Models\Pos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosProducto extends Model
{
    protected $table = 'pos_productos';

    protected $fillable = ['foto', 'cyber_id', 'categoria_id', 'proveedor_id', 'tipo', 'codigo', 'nombre', 'precio', 'costo', 'impuesto_tasa', 'exento', 'controla_stock', 'stock', 'stock_minimo', 'unidad', 'favorito', 'activo', 'en_catalogo', 'descripcion'];

    protected function casts(): array
    {
        return ['precio' => 'decimal:2', 'costo' => 'decimal:2', 'impuesto_tasa' => 'decimal:2', 'stock' => 'decimal:2', 'stock_minimo' => 'decimal:2', 'exento' => 'boolean', 'controla_stock' => 'boolean', 'favorito' => 'boolean', 'activo' => 'boolean', 'en_catalogo' => 'boolean'];
    }

    public function fotoUrl(): ?string
    {
        return $this->foto ? route('pos.productos.foto', ['producto'=>$this->id,'v'=>substr(sha1($this->foto),0,12)]) : null;
    }

    /** Fotos adicionales (la principal es `foto`). */
    public function fotos(): HasMany { return $this->hasMany(PosProductoFoto::class, 'producto_id')->orderBy('orden')->orderBy('id'); }

    /** Todas las fotos para la pantalla interna: la principal primero. */
    public function fotosUrls(): array
    {
        return array_values(array_filter(array_merge([$this->fotoUrl()], $this->fotos->map(fn ($f) => $f->url())->all())));
    }

    public function categoria(): BelongsTo { return $this->belongsTo(PosCategoria::class, 'categoria_id'); }
    public function proveedor(): BelongsTo { return $this->belongsTo(PosProveedor::class, 'proveedor_id'); }
    public function movimientos(): HasMany { return $this->hasMany(PosMovimiento::class, 'producto_id'); }

    /** Tasa de impuesto que aplica a este producto (0 si es exento). */
    public function tasa(PosConfig $cfg): float
    {
        if (!$cfg->usaImpuesto()) {
            return 0.0; // el negocio no trabaja con IVA
        }

        return $this->exento ? 0.0 : (float) ($this->impuesto_tasa ?? $cfg->impuesto_tasa);
    }

    public function stockBajo(): bool
    {
        return $this->controla_stock && (float) $this->stock <= (float) $this->stock_minimo;
    }
}
