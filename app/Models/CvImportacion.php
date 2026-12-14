<?php

namespace App\Models;

use App\Support\Archivos;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Un CV leído de un PDF o una imagen. */
class CvImportacion extends Model
{
    use HasUuids;

    protected $table = 'cv_importaciones';

    protected $guarded = ['id'];

    protected $hidden = ['datos', 'foto'];

    protected static function booted(): void
    {
        static::deleted(function (self $i) {
            $foto = $i->foto;
            DB::afterCommit(fn () => Archivos::borrar($foto));
        });
    }

    protected function casts(): array
    {
        return ['datos' => 'encrypted:array', 'faltan' => 'array', 'atendida_en' => 'datetime'];
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** El admin ve todas; el personal de un negocio, las de su negocio. */
    public function scopeDe($q, User $u)
    {
        return $u->esAdmin() ? $q : $q->where(fn ($w) => $w->where('user_id', $u->id)->orWhere(fn ($x) => $x->whereNotNull('cyber_id')->where('cyber_id', $u->cyber_id)));
    }

    public function pendiente(): bool
    {
        return $this->estado === 'revisar' && !$this->atendida_en;
    }
}
