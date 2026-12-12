<?php

namespace App\Models\Driver;

use Illuminate\Database\Eloquent\Model;

class Enlace extends Model
{
    protected $table = 'driver_enlaces';

    protected $guarded = ['id'];

    protected $hidden = ['clave'];

    protected function casts(): array
    {
        return ['descargar' => 'boolean', 'activo' => 'boolean', 'vence_en' => 'datetime', 'ultimo_acceso' => 'datetime'];
    }

    public function item()
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    /** null si se puede usar; si no, el motivo para mostrar. */
    public function problema(): ?string
    {
        if (!$this->activo) {
            return 'Este enlace fue desactivado.';
        }
        if ($this->vence_en && $this->vence_en->isPast()) {
            return 'Este enlace venció el '.$this->vence_en->timezone(config('app.timezone'))->format('d/m/Y').'.';
        }
        if (!$this->item || $this->item->eliminado_en) {
            return 'El archivo ya no está disponible.';
        }

        return null;
    }

    public function agotado(): bool
    {
        return $this->max_descargas !== null && $this->descargas >= $this->max_descargas;
    }

    public function url(): string
    {
        return route('driver.publico', $this->token);
    }
}
