<?php

namespace App\Models\Driver;

use App\Models\Cyber;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Permiso extends Model
{
    protected $table = 'driver_permisos';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['descargar' => 'boolean', 'vence_en' => 'datetime'];
    }

    public function item()
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cyber()
    {
        return $this->belongsTo(Cyber::class, 'cyber_id');
    }

    /** Permisos vigentes que alcanzan a este usuario (directo o por su negocio). */
    public function scopeDe(Builder $q, User $u): Builder
    {
        return $q->where(fn ($w) => $w->where('user_id', $u->id)->when($u->cyber_id, fn ($x) => $x->orWhere('cyber_id', $u->cyber_id)))
            ->where(fn ($w) => $w->whereNull('vence_en')->orWhere('vence_en', '>', now()));
    }
}
