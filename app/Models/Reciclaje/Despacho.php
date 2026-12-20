<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Despacho extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_despachos';

    use Auditable;

    protected $guarded = [];

    protected $casts = [
        'fecha'           => 'date',
        'verificacion'    => 'array',
        'doc_certificado' => 'boolean',
    ];

    public function ordenTrabajo()
    {
        return $this->belongsTo(OrdenTrabajo::class);
    }

    public function clienteRegistro()
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function contactoCliente()
    {
        return $this->belongsTo(ClienteContacto::class, 'cliente_contacto_id');
    }

    public function transporte()
    {
        return $this->belongsTo(Transporte::class);
    }

    public static function listaRequisitos(): array
    {
        return [
            'Envases limpios',
            'Pintura conforme',
            'Sin deformaciones',
            'Sin fugas',
            'Etiquetas retiradas',
            'Identificación de trazabilidad visible',
            'Certificado de Reacondicionamiento emitido',
            'Cantidad verificada',
        ];
    }

    /** Siguiente número de secuencia N (por año). Empieza en 1. */
    public static function siguienteSecuencia(?int $anio = null): int
    {
        $anio = $anio ?? (int) date('Y');
        return (int) static::whereYear('created_at', $anio)->max('secuencia') + 1;
    }

    /**
     * Arma el código y el número de registro del despacho.
     *   - Código:   FR001              (FR + N)
     *   - Registro: F001-2026-001      (F + N - año - número de viaje)
     */
    public static function construirCodigos($fecha, int $viaje, int $n): array
    {
        $f  = $fecha instanceof \Illuminate\Support\Carbon ? $fecha : \Illuminate\Support\Carbon::parse($fecha);
        $Y  = $f->format('Y');
        $nn = str_pad((string) $n, 3, '0', STR_PAD_LEFT);
        $vv = str_pad((string) $viaje, 3, '0', STR_PAD_LEFT);

        return [
            'codigo'   => "FR{$nn}",
            'registro' => "F{$nn}-{$Y}-{$vv}",
        ];
    }

    /** Recalcula el número de registro cuando cambian viaje o fecha. */
    public function actualizarRegistro(): void
    {
        $n   = $this->secuencia ?? 1;
        $cod = self::construirCodigos($this->fecha ?? now(), (int) ($this->numero_viaje ?? 1), $n);
        $this->codigo = $cod['codigo'];
        $this->numero = $cod['registro'];
        $this->saveQuietly();
    }

    /** (compatibilidad) */
    public static function siguienteNumero(): string
    {
        $n = static::siguienteSecuencia();
        return 'F' . str_pad((string) $n, 3, '0', STR_PAD_LEFT) . '-' . date('Y') . '-001';
    }

    public static function siguienteViaje(): int
    {
        return (int) (static::max('numero_viaje') ?? 0) + 1;
    }
}
