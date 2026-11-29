<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ConfirmacionEnvio
{
    private function huella(Request $r): string
    {
        return hash('sha256', json_encode(Arr::sortRecursive($r->except(['_token', 'confirmacion_envio'])), JSON_THROW_ON_ERROR));
    }

    public function emitir(Request $r, string $canal, array $destino): string
    {
        return Crypt::encryptString(json_encode(['v' => 1, 'id' => (string) Str::uuid(), 'usuario' => $r->user()->id, 'canal' => $canal, 'huella' => $this->huella($r), 'vence' => now()->addMinutes(2)->timestamp, 'destino' => $destino], JSON_THROW_ON_ERROR));
    }

    public function leer(Request $r, string $canal): array
    {
        try {
            $d = json_decode(Crypt::decryptString((string) $r->input('confirmacion_envio')), true, flags: JSON_THROW_ON_ERROR);
            if (($d['v'] ?? null) !== 1 || ! Str::isUuid($d['id'] ?? '') || ($d['usuario'] ?? null) !== $r->user()->id || ($d['canal'] ?? null) !== $canal || ($d['vence'] ?? 0) < now()->timestamp || ! hash_equals((string) ($d['huella'] ?? ''), $this->huella($r))) {
                throw new \RuntimeException;
            }

            return $d;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['general' => 'Confirme nuevamente el destinatario. Los datos cambiaron o la confirmación venció.']);
        }
    }
}
