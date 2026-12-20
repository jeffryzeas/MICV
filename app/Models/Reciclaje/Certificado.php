<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Certificado extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_certificados';

    use Auditable;

    protected $guarded = [];

    protected $casts = [
        'fecha_entrega' => 'date',
        'cantidad'      => 'integer',
    ];

    public function ordenTrabajo()
    {
        return $this->belongsTo(OrdenTrabajo::class);
    }

    public function clienteRegistro()
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function recibidoContacto()
    {
        return $this->belongsTo(ClienteContacto::class, 'recibido_cliente_contacto_id');
    }

    /** Siguiente número de secuencia N (por año). Empieza en 1. */
    public static function siguienteSecuencia(?int $anio = null): int
    {
        $anio = $anio ?? (int) date('Y');
        // Usa el máximo de la secuencia (no el conteo) para no repetir al borrar.
        return (int) static::whereYear('created_at', $anio)->max('secuencia') + 1;
    }

    /**
     * Arma TODOS los códigos a partir de la fecha, el viaje y el número N.
     * Devuelve: codigo, consecutivo, ot, lote.
     *
     *  - Código:      CRI-001
     *  - Consecutivo: CRI-2026-08001   (CRI-año-mes + N)
     *  - Orden (OT):  OT-2026-08-13001 (año-mes-(día-2) + N)
     *  - Lote (REI):  REI-20260815-001-001 (fecha - N - viaje)
     */
    public static function construirCodigos($fecha, int $viaje, int $n): array
    {
        $f   = $fecha instanceof \Illuminate\Support\Carbon ? $fecha : \Illuminate\Support\Carbon::parse($fecha);
        $Y   = $f->format('Y');
        $m   = $f->format('m');
        $Ymd = $f->format('Ymd');
        $nn  = str_pad((string) $n, 3, '0', STR_PAD_LEFT);
        $vv  = str_pad((string) $viaje, 3, '0', STR_PAD_LEFT);
        $dia = str_pad((string) max(1, (int) $f->format('d') - 2), 2, '0', STR_PAD_LEFT);

        return [
            'codigo'      => "CRI-{$nn}",
            'ot_codigo'   => "OT-{$nn}",
            'consecutivo' => "CRI-{$Y}-{$m}{$nn}",
            'ot'          => "OT-{$Y}-{$m}-{$dia}{$nn}",
            'lote'        => \App\Support\Reciclaje::prefijo()."-{$Ymd}-{$nn}-{$vv}",
        ];
    }

    /** (compatibilidad) Consecutivo simple, ya no se usa en la cascada. */
    public static function siguienteConsecutivo(): string
    {
        $anio = date('Y');
        return "CRI-{$anio}-" . str_pad((string) static::siguienteSecuencia(), 3, '0', STR_PAD_LEFT);
    }
}
