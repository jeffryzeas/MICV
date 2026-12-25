<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Bien extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    public const CATEGORIAS = ['sonido' => 'Sonido', 'musica' => 'Instrumentos musicales', 'mueble' => 'Muebles y sillas', 'equipo' => 'Equipo y tecnología', 'cocina' => 'Cocina', 'vehiculo' => 'Vehículos', 'inmueble' => 'Terreno y edificio', 'libro' => 'Libros y Biblias', 'herramienta' => 'Herramientas', 'otro' => 'Otros'];

    public const ESTADOS = ['bueno' => 'Bueno', 'regular' => 'Regular', 'malo' => 'Malo', 'reparacion' => 'En reparación'];

    public const ORIGENES = ['compra' => 'Comprado', 'donacion' => 'Donado', 'hecho' => 'Hecho por la iglesia'];

    protected $table = 'igl_bienes';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['adquirido_en' => 'date', 'baja_en' => 'date', 'valor' => 'decimal:2'];

    public function responsable()
    {
        return $this->belongsTo(Miembro::class, 'responsable_id')->withTrashed();
    }

    public function directiva()
    {
        return $this->belongsTo(Directiva::class);
    }

    public function movimiento()
    {
        return $this->belongsTo(Movimiento::class);
    }
}
