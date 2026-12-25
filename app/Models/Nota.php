<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Nota privada de un usuario. El contenido se guarda cifrado. */
class Nota extends Model
{
    use SoftDeletes;

    public const COLORES = ['blanco', 'amarillo', 'verde', 'celeste', 'rosado', 'morado', 'naranja', 'gris'];

    protected $table = 'notas';

    protected $fillable = ['user_id', 'titulo', 'texto', 'lista', 'color', 'etiqueta', 'fijada', 'archivada', 'recordar_en', 'recordada_en'];

    protected function casts(): array
    {
        return ['titulo' => 'encrypted', 'texto' => 'encrypted', 'lista' => 'encrypted:array', 'fijada' => 'boolean', 'archivada' => 'boolean',
            'recordar_en' => 'datetime', 'recordada_en' => 'datetime'];
    }

    public function paraJs(string $zona): array
    {
        return [
            'id' => $this->id, 'titulo' => (string) $this->titulo, 'texto' => (string) $this->texto, 'lista' => $this->lista ?: [],
            'color' => $this->color, 'etiqueta' => (string) $this->etiqueta, 'fijada' => $this->fijada, 'archivada' => $this->archivada, 'borrada' => $this->trashed(),
            'recordar' => $this->recordar_en?->timezone($zona)->format('Y-m-d\TH:i'), 'vencido' => $this->pendiente(),
            'cuando' => $this->recordar_en?->timezone($zona)->translatedFormat('d M, g:i a'),
            'editada' => $this->updated_at?->timezone($zona)->translatedFormat('d M Y, g:i a'),
        ];
    }

    /** Recordatorio que ya llegó y no se ha marcado como visto. */
    public function pendiente(): bool
    {
        return $this->recordar_en && !$this->recordada_en && $this->recordar_en->isPast();
    }

    public static function recordatorios(int $userId): int
    {
        return static::where('user_id', $userId)->whereNull('recordada_en')->where('recordar_en', '<=', now())->count();
    }
}
