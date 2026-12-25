<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Documento extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    protected $table = 'igl_documentos';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fecha' => 'date', 'vence_en' => 'date', 'anulado_en' => 'datetime', 'datos' => 'array'];

    public function miembro()
    {
        return $this->belongsTo(Miembro::class)->withTrashed();
    }

    public function autor()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function cyber()
    {
        return $this->belongsTo(\App\Models\Cyber::class);
    }

    /** valido | vencido | anulado */
    public function situacion(): string
    {
        return $this->anulado_en ? 'anulado' : ($this->vence_en && $this->vence_en->endOfDay()->isPast() ? 'vencido' : 'valido');
    }

    public function urlValidar(): string
    {
        return route('iglesia.validar', $this->codigo);
    }
}
