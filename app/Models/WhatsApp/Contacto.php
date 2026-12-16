<?php

namespace App\Models\WhatsApp;

use App\Models\Cliente;
use Illuminate\Database\Eloquent\Model;

class Contacto extends Model
{
    protected $table = 'whatsapp_contactos';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ultimo_entrante_en' => 'datetime', 'ultimo_mensaje_en' => 'datetime', 'no_contactar' => 'boolean',
            'etiquetas' => 'array', 'notas' => 'encrypted', 'fijado' => 'boolean', 'archivado' => 'boolean'];
    }

    /** Etapas del cliente en el embudo (CRM). */
    public const ETAPAS = [
        'nuevo' => 'Nuevo', 'interesado' => 'Interesado', 'en_proceso' => 'En proceso',
        'cv_enviado' => 'CV enviado', 'cliente' => 'Cliente', 'cerrado' => 'Cerrado',
    ];

    public function entregas()
    {
        return $this->hasMany(Entrega::class, 'contacto_id');
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function mensajes()
    {
        return $this->hasMany(Mensaje::class, 'contacto_id');
    }

    /** Ventana de atención de 24 h: solo dentro de ella se puede escribir texto libre. */
    public function ventanaAbierta(): bool
    {
        return $this->ultimo_entrante_en && $this->ultimo_entrante_en->gt(now()->subDay());
    }

    public function ventanaCierra(): ?\Illuminate\Support\Carbon
    {
        return $this->ventanaAbierta() ? $this->ultimo_entrante_en->copy()->addDay() : null;
    }

    public function nombre(): string
    {
        return $this->cliente?->nombreCompleto() ?: ($this->nombre_celular ?: ($this->nombre_perfil ?: '+'.$this->wa_id));
    }

    public function numeroBonito(): string
    {
        $n = $this->wa_id;
        if (preg_match('/^(50[2-7])(\d{4})(\d{4})$/', $n, $m)) {
            return "+{$m[1]} {$m[2]} {$m[3]}";
        }

        return '+'.$n;
    }
}
