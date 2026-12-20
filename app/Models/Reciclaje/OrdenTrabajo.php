<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class OrdenTrabajo extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_ordenes_trabajo';

    protected $guarded = [];

    protected $casts = [
        'fecha'            => 'date',
        'cliente_entregar' => 'array',
        'servicios'        => 'array',
        'equipos'          => 'array',
        'desechos'         => 'array',
        'epp'              => 'array',
        'cant_procedencia' => 'integer',
        'cant_procesar'    => 'integer',
        'cantidad'         => 'integer',
    ];

    // -------- Relaciones --------
    public function despachos()    { return $this->hasMany(Despacho::class); }
    public function certificados() { return $this->hasMany(Certificado::class); }
    public function etiquetas()    { return $this->hasMany(Etiqueta::class); }

    // -------- Catálogos --------
    public static function listaServicios(): array
    {
        return [
            'Recepción', 'Clasificación', 'Lavado Interior', 'Lavado Exterior',
            'Eliminación de Etiquetas', 'Inspección', 'Pintura Exterior',
            'Marcado', 'Certificado de Reacondicionamiento', 'Despacho',
        ];
    }

    public static function listaEquipos(): array
    {
        return ['Pistola de Pintura', 'Compresor', 'Cabina de Pintura'];
    }

    public static function listaDesechos(): array
    {
        return [
            'Etiquetas raspado utilizado',
            'Solvente limpieza',
            'Desechos Trapos contaminados',
            'Desechos cubetas vacías contaminados',
            'Desechos Residuos peligrosos generados',
        ];
    }

    public static function listaEpp(): array
    {
        return ['Casco', 'Lentes', 'Guantes', 'Respirador', 'Botas', 'Protector auditivo'];
    }

    /** Texto legible del tipo de envase. */
    public static function tipoEnvaseTexto(?string $tipo): string
    {
        return match ($tipo) {
            'plastico' => 'Tambor plástico',
            'ibc'      => 'Tanqueta IBC',
            default    => 'Tambor metálico',
        };
    }

    /** Genera el siguiente número, ej. OT-2026-00014 (automático). */
    public static function siguienteNumero(): string
    {
        $anio = date('Y');
        $ultimo = static::where('numero', 'like', "OT-{$anio}-%")->orderByDesc('id')->value('numero');
        $n = $ultimo ? ((int) substr($ultimo, -5)) + 1 : 1;
        return "OT-{$anio}-" . str_pad((string) $n, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Genera el código de lote automático con el número de viaje AL FINAL.
     * Ej: REI-20260830-001-05
     */
    public static function generarCodigoLote(int $viaje): string
    {
        $anio = date('Y');
        $seq  = static::whereYear('created_at', $anio)->count() + 1;
        return \App\Support\Reciclaje::prefijo() . '-' . date('Ymd')
            . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT)
            . '-' . str_pad((string) $viaje, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Reconstruye TODOS los códigos (OT, lote, consecutivo, código CRI y etiqueta)
     * a partir de la secuencia N guardada + la fecha y el número de viaje actuales.
     * Se dispara cuando cambian viaje o fecha.
     */
    public function actualizarCodigos(): void
    {
        $n     = $this->secuencia ?? 1;
        $viaje = (int) ($this->numero_viaje ?? 1);
        $fecha = $this->fecha ?? now();

        $cod = \App\Models\Reciclaje\Certificado::construirCodigos($fecha, $viaje, $n);

        $this->numero = $cod['ot'];
        // Instalaciones antiguas podían tener la migración base ya ejecutada
        // antes de que existiera la columna `codigo`. La migración correctiva
        // la agrega; este guard evita un 500 mientras se actualiza el esquema.
        if (Schema::hasColumn($this->getTable(), 'codigo')) {
            $this->codigo = $cod['ot_codigo'];
        }
        $this->codigo_lote = $cod['lote'];
        $this->saveQuietly();

        // Todo vinculado: se refleja en Certificado y Etiqueta.
        $this->certificados()->update([
            'codigo'      => $cod['codigo'],
            'consecutivo' => $cod['consecutivo'],
            'lote'        => $cod['lote'],
        ]);
        $this->etiquetas()->update([
            'codigo_ot'   => $cod['ot'],
            'numero_lote' => $cod['lote'],
        ]);
    }
}
