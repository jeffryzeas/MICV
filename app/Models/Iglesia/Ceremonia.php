<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Ceremonia extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    public const TIPOS = ['bautismo' => ['Bautismo en agua', 'droplets'], 'presentacion' => ['Presentación de niño', 'baby'], 'matrimonio' => ['Matrimonio', 'gem']];

    protected $table = 'igl_ceremonias';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fecha' => 'date', 'nacimiento' => 'date', 'testigos' => 'array'];

    public function miembro()
    {
        return $this->belongsTo(Miembro::class)->withTrashed();
    }

    public function miembro2()
    {
        return $this->belongsTo(Miembro::class, 'miembro2_id')->withTrashed();
    }

    public function nino()
    {
        return $this->belongsTo(Nino::class);
    }

    public function documentos()
    {
        return $this->hasMany(Documento::class)->orderByDesc('id');
    }

    public function titular(): string
    {
        return $this->tipo === 'matrimonio' ? trim($this->nombre.' y '.$this->nombre2) : $this->nombre;
    }
}
