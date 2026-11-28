<?php

namespace App\Models;

use App\Support\Archivos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CvSolicitud extends Model
{
    protected $table = 'cv_solicitudes';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['id'];

    protected $hidden = ['token', 'token_hash', 'datos', 'foto'];

    protected static function booted(): void
    {
        static::deleted(function (self $s) {
            $foto = $s->foto;
            DB::afterCommit(fn () => Archivos::borrar($foto));
        });
    }

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'datos' => 'encrypted:array', 'vence_en' => 'datetime', 'revocado_en' => 'datetime', 'recibido_en' => 'datetime', 'atendida_en' => 'datetime', 'descartada_en' => 'datetime'];
    }

    public function cyber()
    {
        return $this->belongsTo(Cyber::class);
    }

    public function creador()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function scopeDe($q, User $u)
    {
        return $u->esAdmin() ? $q : $q->whereNotNull('cyber_id')->where('cyber_id', $u->cyber_id);
    }

    public function abierto(): bool
    {
        return ! $this->revocado_en && ! $this->recibido_en && $this->vence_en->isFuture()
            && $this->creador?->activo && $this->creador->tienePermiso('autoservicio')
            && ($this->creador->esAdmin() || ($this->creador->rol === 'cyber' && $this->creador->cyber_id === $this->cyber_id))
            && ($this->cyber_id === null || $this->cyber?->activo);
    }

    public function estado(): string
    {
        return match (true) {
            (bool) $this->atendida_en => 'Guardada',
            (bool) $this->descartada_en => 'Descartada',
            (bool) $this->recibido_en => 'Por revisar',
            (bool) $this->revocado_en => 'Revocado',
            ! $this->abierto() => 'Caducado',
            default => 'Disponible',
        };
    }

    public static function bloquearPendiente(string $id, User $u): self
    {
        $s = self::de($u)->whereKey($id)->lockForUpdate()->firstOrFail();
        abort_unless($s->recibido_en && ! $s->atendida_en && ! $s->descartada_en, 409, 'Esta solicitud ya fue atendida.');

        return $s;
    }
}
