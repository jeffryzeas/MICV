<?php

namespace App\Models\Iglesia;

use App\Models\Cliente;
use App\Models\User;
use App\Support\Archivos;
use App\Support\Iglesia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Miembro extends Model
{
    use Concerns\DeLaIglesia, SoftDeletes;

    public const CON_CAMPO = true;

    protected $table = 'igl_miembros';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = [
        'fecha_nacimiento' => 'date', 'fecha_conversion' => 'date', 'fecha_ingreso' => 'date', 'bautizado_en' => 'date', 'espiritu_santo_en' => 'date',
        'espiritu_santo' => 'boolean', 'cliente_propio' => 'boolean', 'notas' => 'encrypted',
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function conyugeMiembro()
    {
        return $this->belongsTo(self::class, 'conyuge_id');
    }

    /** Hijos registrados como niños de la iglesia. */
    public function hijos()
    {
        return Nino::where(fn ($q) => $q->where('madre_id', $this->id)->orWhere('padre_id', $this->id))->orderBy('fecha_nacimiento');
    }

    /** Domingos en los que se le pasó lista. */
    public function domingos()
    {
        return $this->hasMany(CultoPersona::class);
    }

    public function historial()
    {
        return $this->hasMany(Historial::class)->orderByDesc('fecha')->orderByDesc('id');
    }

    public function cargos()
    {
        return $this->hasMany(Cargo::class)->orderByDesc('desde');
    }

    public function directivas()
    {
        return $this->belongsToMany(Directiva::class, 'igl_directiva_miembros')->withPivot('cargo');
    }

    public function movimientos()
    {
        return $this->hasMany(Movimiento::class);
    }

    public function documentos()
    {
        return $this->hasMany(Documento::class)->orderByDesc('id');
    }

    public function scopeBuscar($q, ?string $t)
    {
        foreach (array_filter(preg_split('/\s+/', trim((string) $t))) as $p) {
            $l = '%'.addcslashes($p, '%_\\').'%';
            $doc = preg_replace('/[^A-Za-z0-9]/', '', $p);
            $q->where(function ($w) use ($l, $doc) {
                foreach (['primer_nombre', 'segundo_nombre', 'primer_apellido', 'segundo_apellido', 'codigo', 'telefono'] as $c) {
                    $w->orWhere($c, 'like', $l);
                }
                if (strlen($doc) > 2) {
                    $w->orWhere('numero_documento', 'like', '%'.$doc.'%');
                }
            });
        }

        return $q;
    }

    public function nombreCompleto(): string
    {
        return trim(implode(' ', array_filter([$this->primer_nombre, $this->segundo_nombre, $this->primer_apellido, $this->segundo_apellido])));
    }

    public function iniciales(): string
    {
        return mb_strtoupper(mb_substr((string) $this->primer_nombre, 0, 1).mb_substr((string) $this->primer_apellido, 0, 1));
    }

    public function edad(): ?int
    {
        return $this->fecha_nacimiento?->age;
    }

    public function documentoFormateado(): string
    {
        return (new Cliente(['tipo_documento' => $this->tipo_documento, 'numero_documento' => $this->numero_documento]))->documentoFormateado();
    }

    public function tipoDocumentoLegible(): string
    {
        return (new Cliente(['tipo_documento' => $this->tipo_documento]))->tipoDocumentoLegible();
    }

    public function estadoLegible(): string
    {
        return Iglesia::ESTADOS[$this->estado] ?? $this->estado;
    }

    public function rutaFoto(): ?string
    {
        return Archivos::existe($this->foto) ? $this->foto : null;
    }

    /** Cambia un «o/a» según el sexo: g('bautizado', 'bautizada'). */
    public function g(string $m, string $f): string
    {
        return $this->sexo === 'F' ? $f : $m;
    }

    public function cargosVigentes(): string
    {
        return $this->cargos->filter(fn ($c) => !$c->hasta || $c->hasta->endOfDay()->isFuture())->pluck('cargo')->unique()->implode(', ');
    }

    /** Anota un hecho en su historial y, si corresponde, cambia su estado. */
    public function anotar(string $tipo, $fecha, ?string $detalle = null, ?User $autor = null): Historial
    {
        $antes = $this->estado;
        $despues = Iglesia::HECHOS[$tipo][2] ?? null;
        // Un bautismo no saca a nadie de «trasladado» o «fallecido» si se registra con atraso, ni de una disciplina.
        if ($tipo === 'bautismo' && !in_array($antes, ['catecumeno', 'amigo'], true)
            && !($antes === 'pasivo' && !$this->historial()->whereIn('tipo', ['descarrio', 'disciplina'])->exists())) {
            $despues = null;
        }
        // Un amigo que acepta a Cristo o se reconcilia empieza como catecúmeno, si todavía no está bautizado.
        if ($antes === 'amigo' && in_array($tipo, ['conversion', 'reconciliacion'], true)) {
            $despues = $this->bautizado_en ? 'activo' : 'catecumeno';
        }
        if ($despues && $despues !== $antes) {
            $this->update(['estado' => $despues]);
        }

        $h = (new Historial)->forceFill(['cyber_id' => $this->cyber_id, 'miembro_id' => $this->id, 'tipo' => $tipo, 'fecha' => $fecha ?: now()->toDateString(), 'detalle' => $detalle,
            'estado_antes' => $antes, 'estado_despues' => $this->estado, 'user_id' => $autor?->id ?? auth()->id()]);
        $h->save();

        return $h;
    }
}
