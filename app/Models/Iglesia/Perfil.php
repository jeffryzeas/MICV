<?php

namespace App\Models\Iglesia;

use App\Models\Cyber;
use App\Support\Archivos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Datos, logo y firmas que salen en los documentos de la iglesia. */
class Perfil extends Model
{
    protected $table = 'igl_perfiles';

    protected $guarded = ['id', 'cyber_id', 'contadores'];

    protected $casts = ['contadores' => 'array'];

    public static function de(Cyber $c): self
    {
        if ($p = static::where('cyber_id', $c->id)->first()) {
            return $p;
        }
        try {
            $p = (new static)->forceFill(['cyber_id' => $c->id, 'nombre' => $c->nombre, 'direccion' => $c->direccion, 'telefono' => $c->telefono, 'correo' => $c->correo,
                'moneda' => \App\Support\PosPaises::PAISES[$c->pais ?: 'NI'][0] ?? 'NIO']);
            $p->save();
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Dos pantallas a la vez: la otra ya lo creó.
        }

        return static::where('cyber_id', $c->id)->firstOrFail();
    }

    /** Siguiente número de una serie (miembros, recibos, certificados…), sin repetir aunque dos personas guarden a la vez. */
    public static function siguiente(int $cyberId, string $serie, string $prefijo, int $largo = 4, bool $porAnio = true): string
    {
        static::de(Cyber::findOrFail($cyberId)); // la primera vez todavía no existe la fila

        return DB::transaction(function () use ($cyberId, $serie, $prefijo, $largo, $porAnio) {
            $p = static::where('cyber_id', $cyberId)->lockForUpdate()->firstOrFail();
            $clave = $serie.($porAnio ? '-'.now()->year : '');
            $c = $p->contadores ?: [];
            $c[$clave] = ($c[$clave] ?? 0) + 1;
            $p->forceFill(['contadores' => $c])->save();

            return $prefijo.'-'.($porAnio ? now()->year.'-' : '').str_pad((string) $c[$clave], $largo, '0', STR_PAD_LEFT);
        });
    }

    public function cyber()
    {
        return $this->belongsTo(Cyber::class);
    }

    /** El miembro registrado como pastor: su nombre sale en todos los documentos. */
    public function pastor()
    {
        return $this->belongsTo(Miembro::class, 'pastor_id')->withoutGlobalScopes();
    }

    public function cargoPastor(): string
    {
        return $this->pastor?->sexo === 'F' ? 'Pastora' : 'Pastor';
    }

    public function nombreIglesia(): string
    {
        return (string) ($this->nombre ?: $this->cyber?->nombre);
    }

    /** Logo de la iglesia; si no subió uno, el del negocio. */
    public function logoData(): ?string
    {
        return Archivos::dataUri($this->logo) ?: Archivos::dataUri($this->cyber?->logo);
    }

    public function lugar(): string
    {
        return implode(', ', array_filter([$this->municipio, $this->departamento]));
    }

    /** Lo que se copia en cada documento emitido: aunque después cambien los datos, el documento no cambia. */
    public function copia(): array
    {
        return ['nombre' => $this->nombreIglesia()] + $this->only(['denominacion', 'lema', 'personeria', 'direccion', 'municipio', 'departamento', 'telefono', 'correo', 'presbiterio', 'pastor_nombre', 'secretario_nombre'])
            + ['color' => $this->cyber?->color_primario ?: '#0B3C74', 'color2' => $this->cyber?->color_secundario ?: '#C9971F'];
    }
}
