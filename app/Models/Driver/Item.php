<?php

namespace App\Models\Driver;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Item extends Model
{
    protected $table = 'driver_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'favorito' => 'boolean', 'eliminado_en' => 'datetime', 'ultimo_acceso' => 'datetime', 'tamano' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (Item $i) {
            $i->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function padre()
    {
        return $this->belongsTo(Item::class, 'parent_id');
    }

    public function hijos()
    {
        return $this->hasMany(Item::class, 'parent_id');
    }

    public function versiones()
    {
        return $this->hasMany(Version::class, 'item_id')->orderByDesc('numero');
    }

    public function version()
    {
        return $this->belongsTo(Version::class, 'version_id');
    }

    public function permisos()
    {
        return $this->hasMany(Permiso::class, 'item_id');
    }

    public function enlaces()
    {
        return $this->hasMany(Enlace::class, 'item_id');
    }

    public function dueno()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function scopeVivos(Builder $q): Builder
    {
        return $q->whereNull('eliminado_en');
    }

    public function esCarpeta(): bool
    {
        return $this->tipo === 'carpeta';
    }

    /** Cadena de carpetas desde la raíz hasta este elemento (incluido). */
    public function ruta(): array
    {
        $ruta = [];
        $i = $this;
        $vistos = [];
        while ($i && !isset($vistos[$i->id])) {
            $vistos[$i->id] = true;
            array_unshift($ruta, $i);
            $i = $i->parent_id ? Item::find($i->parent_id) : null;
        }

        return $ruta;
    }

    /** IDs de este elemento y de todas sus carpetas superiores. */
    public function ancestrosIds(): array
    {
        return array_map(fn ($i) => $i->id, $this->ruta());
    }

    /** IDs de todo lo que está dentro (recursivo), sin incluirse. */
    public function descendientesIds(): array
    {
        $ids = [];
        $nivel = [$this->id];
        while ($nivel) {
            $nivel = Item::whereIn('parent_id', $nivel)->pluck('id')->all();
            $ids = array_merge($ids, $nivel);
        }

        return $ids;
    }

    public function meta(string $clave, $defecto = null)
    {
        return data_get($this->meta, $clave, $defecto);
    }

    public function ponerMeta(array $valores): void
    {
        $this->meta = array_replace_recursive($this->meta ?? [], $valores);
    }
}
