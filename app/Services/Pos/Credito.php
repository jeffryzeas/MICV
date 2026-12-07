<?php

namespace App\Services\Pos;

use App\Models\Cliente;
use App\Models\Pos\PosCaja;
use App\Models\Pos\PosCajaMovimiento;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosCuenta;
use App\Models\Pos\PosCuentaMovimiento;
use App\Models\User;
use App\Models\Actividad;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cuentas por cobrar (crédito / fiado).
 * Cada cambio de saldo queda como un movimiento con el saldo resultante, como un estado de cuenta.
 */
class Credito
{
    /** Cuenta del cliente en el negocio, bloqueada para la transacción en curso. */
    public static function cuenta(PosConfig $cfg, int $clienteId, bool $crear = true): ?PosCuenta
    {
        $cuenta = PosCuenta::where('cyber_id', $cfg->cyber_id)->where('cliente_id', $clienteId)->lockForUpdate()->first();
        if ($cuenta || !$crear) {
            return $cuenta;
        }
        abort_unless(Cliente::whereKey($clienteId)->exists(), 422, 'El cliente no existe.');
        PosCuenta::firstOrCreate(['cyber_id' => $cfg->cyber_id, 'cliente_id' => $clienteId], ['limite' => $cfg->credito_limite, 'activo' => true]);

        return PosCuenta::where('cyber_id', $cfg->cyber_id)->where('cliente_id', $clienteId)->lockForUpdate()->first();
    }

    /** Valida que una venta a crédito por $monto quepa en la cuenta. Devuelve la cuenta bloqueada. */
    public static function validarCargo(PosConfig $cfg, ?int $clienteId, float $monto): PosCuenta
    {
        if (!$cfg->credito_activo) {
            throw ValidationException::withMessages(['pagos' => 'Las ventas a crédito no están activas. Actívelas en la configuración del POS.']);
        }
        if (!$clienteId) {
            throw ValidationException::withMessages(['pagos' => 'Para vender a crédito, elija un cliente registrado.']);
        }
        $cuenta = self::cuenta($cfg, $clienteId);
        if (!$cuenta->activo) {
            throw ValidationException::withMessages(['pagos' => 'La cuenta de crédito de este cliente está suspendida.']);
        }
        $disponible = $cuenta->disponible();
        if ($disponible !== null && $monto - $disponible > 0.005) {
            throw ValidationException::withMessages(['pagos' => 'Supera el límite de crédito. Disponible: ' . $cfg->dinero($disponible) . '.']);
        }

        return $cuenta;
    }

    /** Registra un movimiento y actualiza el saldo. $monto positivo aumenta la deuda. */
    public static function mover(PosCuenta $cuenta, string $tipo, float $monto, array $extra = []): PosCuentaMovimiento
    {
        $cuenta = PosCuenta::whereKey($cuenta->id)->lockForUpdate()->firstOrFail();
        $saldo = round((float) $cuenta->saldo + $monto, 2);
        $cuenta->update(['saldo' => $saldo]);

        return PosCuentaMovimiento::create($extra + [
            'cuenta_id' => $cuenta->id, 'cyber_id' => $cuenta->cyber_id, 'tipo' => $tipo, 'monto' => round($monto, 2), 'saldo' => $saldo,
        ]);
    }

    /**
     * Abono a la cuenta. Si es en efectivo, entra a la caja abierta.
     *
     * @param  array{monto: float|string, metodo: string, referencia?: ?string, notas?: ?string, clave_operacion?: ?string}  $d
     */
    public static function abonar(PosConfig $cfg, PosCuenta $cuenta, array $d, User $u): PosCuentaMovimiento
    {
        if (!$u->tienePermiso('pos.credito') || (!$u->esAdmin() && (int) $u->cyber_id !== (int) $cfg->cyber_id)) {
            throw ValidationException::withMessages(['monto' => 'No tiene permiso para recibir abonos en este negocio.']);
        }

        return DB::transaction(function () use ($cfg, $cuenta, $d, $u) {
            if (!empty($d['clave_operacion'])) {
                $anterior = PosCuentaMovimiento::where('cyber_id', $cfg->cyber_id)->where('clave_operacion', $d['clave_operacion'])->first();
                if ($anterior) {
                    return $anterior;
                }
            }
            $cuenta = PosCuenta::whereKey($cuenta->id)->where('cyber_id', $cfg->cyber_id)->lockForUpdate()->firstOrFail();
            $monto = round((float) $d['monto'], 2);
            if ($monto <= 0) {
                throw ValidationException::withMessages(['monto' => 'Escriba el monto del abono.']);
            }
            if ($monto - (float) $cuenta->saldo > 0.005) {
                throw ValidationException::withMessages(['monto' => 'El abono es mayor que lo que debe (' . $cfg->dinero(max(0, (float) $cuenta->saldo)) . ').']);
            }
            $metodos = array_column($cfg->metodosActivos(), 'clave');
            if (!in_array($d['metodo'], $metodos, true)) {
                throw ValidationException::withMessages(['metodo' => 'Ese método de pago no está activo.']);
            }
            $caja = null;
            if ($d['metodo'] === 'efectivo') {
                $caja = PosCaja::where('cyber_id', $cfg->cyber_id)->where('estado', 'abierta')->lockForUpdate()->first();
                if (!$caja) {
                    throw ValidationException::withMessages(['metodo' => 'Para recibir efectivo, abra la caja primero.']);
                }
            }
            [, $numero] = $cfg->tomarDocumento('recibo');
            $mov = self::mover($cuenta, 'abono', -$monto, [
                'caja_id' => $caja?->id, 'user_id' => $u->id, 'metodo' => $d['metodo'], 'numero' => $numero,
                'referencia' => $d['referencia'] ?? null, 'notas' => $d['notas'] ?? null, 'clave_operacion' => $d['clave_operacion'] ?? null,
            ]);
            if ($caja) {
                PosCajaMovimiento::create(['caja_id' => $caja->id, 'user_id' => $u->id, 'tipo' => 'abono', 'monto' => $monto, 'motivo' => 'Abono ' . $numero . ' · ' . $cuenta->cliente?->nombreCompleto()]);
            }
            Actividad::registrar('pos_abono', $numero . ' · ' . $cfg->dinero($monto));

            return $mov;
        });
    }
}
