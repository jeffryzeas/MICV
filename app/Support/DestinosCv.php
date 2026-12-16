<?php

namespace App\Support;

use App\Models\Cliente;
use App\Models\User;
use App\Services\WhatsApp\Mensajeria;

/**
 * A qué número se manda el CV por WhatsApp o Telegram: siempre el registrado.
 * Si quien envía es el propio cliente, a su número verificado (o el de su ficha);
 * si es el negocio, al número del cliente.
 */
class DestinosCv
{
    /** Número de WhatsApp en dígitos (50688887777) o null. */
    public static function whatsapp(User $u, Cliente $c): ?string
    {
        $cuenta = $u->esCliente() ? $u : $c->usuario;
        if ($cuenta?->whatsapp_verificado_en && $cuenta->whatsapp_telefono) {
            return (string) $cuenta->whatsapp_telefono;
        }

        return self::deFicha($c);
    }

    /** Número de Telegram con «+» (+50688887777) o null. */
    public static function telegram(User $u, Cliente $c): ?string
    {
        $cuenta = $u->esCliente() ? $u : $c->usuario;
        if ($cuenta?->telegram_verificado_en && $cuenta->telegram_telefono) {
            return (string) $cuenta->telegram_telefono;
        }
        $wa = self::deFicha($c);

        return $wa ? '+'.$wa : null;
    }

    private static function deFicha(Cliente $c): ?string
    {
        $cod = $c->telefono_codigo_pais ?: ($c->datosPais()['telefono'] ?? '');

        return $c->telefono ? Mensajeria::waId($cod ?: '+505', $c->telefono) : null;
    }

    /** «+506 8888 7777» para mostrar. */
    public static function bonito(?string $numero): ?string
    {
        $d = preg_replace('/\D/', '', (string) $numero);
        if ($d === '') {
            return null;
        }

        return preg_match('/^(50[2-7])(\d{4})(\d{4})$/', $d, $m) ? "+{$m[1]} {$m[2]} {$m[3]}" : '+'.$d;
    }
}
