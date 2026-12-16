<?php

namespace App\Models\WhatsApp;

use Illuminate\Database\Eloquent\Model;

class Plantilla extends Model
{
    protected $table = 'whatsapp_plantillas';

    protected $guarded = ['id'];

    public const ESTADOS = ['APPROVED' => 'Aprobada', 'PENDING' => 'En revisión', 'REJECTED' => 'Rechazada', 'PAUSED' => 'Pausada', 'DISABLED' => 'Desactivada', 'IN_APPEAL' => 'En apelación', 'PENDING_DELETION' => 'Borrándose', 'LIMIT_EXCEEDED' => 'Límite excedido', 'ARCHIVED' => 'Archivada'];

    public const CATEGORIAS = ['UTILITY' => 'Servicio (avisos, recordatorios, entregas)', 'MARKETING' => 'Promoción', 'AUTHENTICATION' => 'Códigos de verificación'];

    protected function casts(): array
    {
        return ['botones' => 'array', 'variables' => 'array'];
    }

    public function aprobada(): bool
    {
        return $this->estado === 'APPROVED';
    }

    /** Plantillas de ejemplo de Meta: solo salen desde los números de prueba, nunca desde un número real. */
    public function deEjemplo(): bool
    {
        return $this->nombre === 'hello_world';
    }

    /** Se puede mandar a clientes desde el número real. */
    public function enviable(): bool
    {
        return $this->aprobada() && !$this->deEjemplo();
    }

    /** Cantidad de variables {{1}}, {{2}}… del cuerpo. */
    public function cantidadVariables(): int
    {
        preg_match_all('/\{\{(\d+)\}\}/', $this->cuerpo, $m);

        return $m[1] ? max(array_map('intval', $m[1])) : 0;
    }
}
