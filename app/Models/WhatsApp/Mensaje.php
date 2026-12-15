<?php

namespace App\Models\WhatsApp;

use App\Models\User;
use App\Support\Archivos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Mensaje extends Model
{
    protected $table = 'whatsapp_mensajes';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::deleted(function (self $m) {
            $a = $m->archivo;
            DB::afterCommit(fn () => Archivos::borrar($a));
        });
    }

    protected function casts(): array
    {
        return ['cuerpo' => 'encrypted', 'datos' => 'encrypted:array', 'programado_para' => 'datetime', 'enviado_en' => 'datetime'];
    }

    public function contacto()
    {
        return $this->belongsTo(Contacto::class, 'contacto_id');
    }

    public function plantilla()
    {
        return $this->belongsTo(Plantilla::class, 'plantilla_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
