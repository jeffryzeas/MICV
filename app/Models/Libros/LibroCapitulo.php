<?php

namespace App\Models\Libros;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LibroCapitulo extends Model
{
    protected $table = 'libro_capitulos';
    protected $fillable = ['libro_id', 'orden', 'titulo', 'resumen', 'contenido', 'estado', 'error', 'palabras', 'ia'];
    protected function casts(): array { return ['ia' => 'boolean']; }

    protected static function booted(): void
    {
        static::saving(function (self $c) {
            $c->palabras = $c->contenido ? str_word_count(strip_tags($c->contenido), 0, 'áéíóúüñÁÉÍÓÚÜÑ') : 0;
            if ($c->isDirty('contenido') && $c->estado !== 'generando') $c->estado = filled($c->contenido) ? 'listo' : 'vacio';
        });
    }

    public function libro(): BelongsTo { return $this->belongsTo(Libro::class, 'libro_id'); }
}
