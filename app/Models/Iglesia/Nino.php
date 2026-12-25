<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Nino extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    protected $table = 'igl_ninos';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fecha_nacimiento' => 'date', 'presentado_en' => 'date', 'acepto_en' => 'date', 'activo' => 'boolean', 'codigo_nacimiento' => 'encrypted', 'salud' => 'encrypted', 'notas' => 'encrypted'];

    protected static function booted(): void
    {
        // Un maestro ve solo a los niños de sus clases.
        static::addGlobalScope('maestro', function ($q) {
            if (\App\Support\Iglesia::negocioId() && \App\Support\Iglesia::soloSusClases()) {
                $q->whereHas('clase');
            }
        });
        static::creating(function (self $n) {
            $n->codigo = $n->codigo ?: Perfil::siguiente((int) ($n->cyber_id ?: \App\Support\Iglesia::negocioId()), 'nino', 'N', 4, false);
        });
        static::saving(function (self $n) {
            $n->codigo_hash = filled($n->codigo_nacimiento) ? hash_hmac('sha256', $n->codigo_nacimiento, (string) config('app.key')) : null;
        });
    }

    public function clase()
    {
        return $this->belongsTo(Clase::class);
    }

    public function miembro()
    {
        return $this->belongsTo(Miembro::class);
    }

    public function madreMiembro()
    {
        return $this->belongsTo(Miembro::class, 'madre_id');
    }

    public function padreMiembro()
    {
        return $this->belongsTo(Miembro::class, 'padre_id');
    }

    public function scopeBuscar($q, ?string $t)
    {
        foreach (array_filter(preg_split('/\s+/', trim((string) $t))) as $p) {
            $l = '%'.addcslashes($p, '%_\\').'%';
            $q->where(function ($w) use ($l) {
                foreach (['nombres', 'apellidos', 'codigo', 'madre', 'padre', 'responsable'] as $c) {
                    $w->orWhere($c, 'like', $l);
                }
            });
        }

        return $q;
    }

    public function asistencias()
    {
        return $this->hasMany(Asistencia::class)->orderByDesc('fecha');
    }

    public function seguimientos()
    {
        return $this->hasMany(Seguimiento::class)->orderByDesc('fecha')->orderByDesc('id');
    }

    public function nombreCompleto(): string
    {
        return trim($this->nombres.' '.$this->apellidos);
    }

    public function edad(): ?int
    {
        return $this->fecha_nacimiento?->age;
    }

    public function iniciales(): string
    {
        return mb_strtoupper(mb_substr($this->nombres, 0, 1).mb_substr($this->apellidos, 0, 1));
    }
}
