<?php

namespace App\Models\Libros;

use App\Models\User;
use App\Services\Libros\Kdp;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Libro para publicar en Amazon KDP (impreso y eBook). */
class Libro extends Model
{
    protected $table = 'libros';

    protected $fillable = [
        'user_id', 'titulo', 'subtitulo', 'autor_nombre', 'autor_apellidos', 'serie', 'edicion', 'tipo', 'idioma', 'tema', 'publico', 'tono',
        'tamano', 'papel', 'tipografia', 'dedicatoria', 'epigrafe', 'agradecimientos', 'sobre_autor', 'contraportada', 'descripcion',
        'palabras_clave', 'categorias', 'isbn', 'portada_plantilla', 'portada_color1', 'portada_color2', 'portada_imagen', 'ia_texto',
        'estado', 'error', 'paginas', 'archivos', 'armado_en',
    ];

    protected function casts(): array
    {
        return ['palabras_clave' => 'array', 'categorias' => 'array', 'archivos' => 'array', 'ia_texto' => 'boolean', 'armado_en' => 'datetime'];
    }

    public const TIPOS = [
        'guia' => 'Guía o no ficción', 'espiritual' => 'Espiritualidad y misterio', 'novela' => 'Novela', 'cuentos' => 'Cuentos',
        'infantil' => 'Infantil ilustrado', 'cuaderno' => 'Cuaderno o actividades',
    ];

    public const TIPOGRAFIAS = [
        'garamond' => ['EB Garamond', 'Clásica, de libro de editorial'],
        'lora' => ['Lora', 'Moderna y muy legible'],
        'playfair' => ['Playfair Display', 'Elegante, con contraste'],
    ];

    public const PLANTILLAS_PORTADA = [
        'mistico' => 'Místico (cielo nocturno y luz)', 'clasico' => 'Clásico (marco dorado)', 'moderno' => 'Moderno (bloques de color)',
        'minimal' => 'Minimalista (claro)', 'foto' => 'Foto a página completa',
    ];

    public function usuario(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }

    public function capitulos(): HasMany { return $this->hasMany(LibroCapitulo::class, 'libro_id')->orderBy('orden')->orderBy('id'); }

    public function autor(): string { return trim($this->autor_nombre.' '.$this->autor_apellidos); }

    public function tituloCompleto(): string { return $this->titulo.($this->subtitulo ? ': '.$this->subtitulo : ''); }

    public function medidas(): array { return Kdp::tamano($this->tamano); }

    public function palabras(): int { return (int) $this->capitulos->sum('palabras'); }

    public function archivo(string $clave): ?string { return $this->archivos[$clave] ?? null; }

    public function directorio(): string { return 'libros/'.$this->id; }
}
