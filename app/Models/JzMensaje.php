<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JzMensaje extends Model
{
    protected $table = "jz_mensajes";

    protected $guarded = [];

    protected $hidden = ["llave"];

    protected function casts(): array
    {
        // Texto, datos extra y la llave del adjunto quedan cifrados en la base de datos (APP_KEY).
        return [
            "texto" => "encrypted",
            "meta" => "encrypted:array",
            "llave" => "encrypted",
            "sistema" => "boolean",
            "reenviado" => "boolean",
            "una_vez" => "boolean",
            "abierto_en" => "datetime",
            "escuchado_en" => "datetime",
            "expira_en" => "datetime",
            "eliminado_en" => "datetime",
            "editado_en" => "datetime",
        ];
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, "user_id");
    }

    public function chat()
    {
        return $this->belongsTo(JzChat::class, "chat_id");
    }

    public function respuesta()
    {
        return $this->belongsTo(JzMensaje::class, "respuesta_id");
    }

    public function reacciones()
    {
        return $this->hasMany(JzReaccion::class, "mensaje_id");
    }
}
