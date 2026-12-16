<?php

namespace App\Models\WhatsApp;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Un CV o una tarjeta ofrecidos por WhatsApp: el cliente toca «Sí» y se le envía. */
class Entrega extends Model
{
    protected $table = 'whatsapp_entregas';

    protected $guarded = ['id'];

    public const TIPOS = ['cv' => 'currículum (CV)', 'tarjeta' => 'tarjeta de presentación'];

    public const ESTADOS = [
        'esperando' => 'Esperando el «Sí»', 'enviando' => 'Enviando…', 'enviado' => 'Enviado',
        'rechazado' => 'No lo quiso', 'vencido' => 'Venció', 'fallido' => 'No se pudo enviar',
    ];

    /** Días que se espera la respuesta del cliente. */
    public const DIAS = 7;

    protected function casts(): array
    {
        return ['opciones' => 'array', 'respondido_en' => 'datetime'];
    }

    public function contacto()
    {
        return $this->belongsTo(Contacto::class);
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function vencida(): bool
    {
        return $this->created_at && $this->created_at->lt(now()->subDays(self::DIAS));
    }
}
