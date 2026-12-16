<?php

namespace App\Models\WhatsApp;

use Illuminate\Database\Eloquent\Model;

/** Respuesta rápida del chat («/hola» → texto guardado). */
class Respuesta extends Model
{
    protected $table = 'whatsapp_respuestas';

    protected $fillable = ['atajo', 'texto'];
}
