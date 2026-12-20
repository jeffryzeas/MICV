<?php

namespace App\Models\Reciclaje;

use Illuminate\Database\Eloquent\Model;

class InformeEstanonLinea extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_informe_estanon_lineas';
    protected $guarded = [];

    protected $casts = [
        'boleta_fecha' => 'date',
        'peso' => 'decimal:2',
    ];

    public function informe()
    {
        return $this->belongsTo(InformeEstanon::class, 'informe_estanon_id');
    }

    public function comentarioCompleto(): string
    {
        return collect([$this->comentario_origen, $this->comentario_manual])
            ->filter(fn ($v) => trim((string) $v) !== '')
            ->unique()
            ->implode(' · ');
    }
}
