<?php

namespace App\Services\Libros;

use App\Models\Configuracion;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente sencillo de la API de Google Gemini (plan gratis o pagado).
 * La llave se guarda cifrada en Configuración; el modelo se puede cambiar sin tocar código.
 */
class Gemini
{
    public const MODELO = 'gemini-flash-lite-latest';
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public static function configurado(): bool
    {
        return filled(self::llave());
    }

    private static function llave(): ?string
    {
        return Configuracion::actualSegura()?->gemini_api_key ?: config('services.gemini.key');
    }

    public static function modelo(): string
    {
        return Configuracion::actualSegura()?->gemini_modelo ?: (config('services.gemini.model') ?: self::MODELO);
    }

    /** Texto libre. */
    public function texto(string $instruccion, string $pedido, float $temperatura = 0.8, int $max = 8192): string
    {
        return $this->llamar($instruccion, $pedido, $temperatura, $max, false);
    }

    /** Respuesta en JSON ya decodificada. */
    public function json(string $instruccion, string $pedido, float $temperatura = 0.7, int $max = 8192): array
    {
        $t = $this->llamar($instruccion, $pedido, $temperatura, $max, true);
        $t = trim(preg_replace('/^```(?:json)?|```$/m', '', $t));
        $d = json_decode($t, true);
        if (!is_array($d)) {
            throw new RuntimeException('La IA respondió en un formato inesperado. Intente de nuevo.');
        }

        return $d;
    }

    private function llamar(string $instruccion, string $pedido, float $temperatura, int $max, bool $json): string
    {
        $llave = self::llave();
        if (!$llave) {
            throw new RuntimeException('Falta la llave de Gemini. Póngala en Libros → Conectar Gemini.');
        }
        $cuerpo = [
            'systemInstruction' => ['parts' => [['text' => $instruccion]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $pedido]]]],
            'generationConfig' => array_filter(['temperature' => $temperatura, 'maxOutputTokens' => $max, 'responseMimeType' => $json ? 'application/json' : null]),
        ];
        $r = Http::timeout(120)->connectTimeout(15)->retry(2, 2000, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException, false)
            ->withHeaders(['x-goog-api-key' => $llave])->acceptJson()->post(sprintf(self::URL, rawurlencode(self::modelo())), $cuerpo);

        if ($r->status() === 429) {
            throw new LimiteGemini('Se llegó al límite gratis de Gemini por ahora. Espere un minuto e intente de nuevo.');
        }
        if (in_array($r->status(), [400, 401, 403], true)) {
            $msg = $r->json('error.message') ?: 'solicitud rechazada';
            throw new RuntimeException(str_contains(strtolower($msg), 'api key') ? 'La llave de Gemini no es válida. Revísela en Conectar Gemini.' : 'Gemini rechazó el pedido: '.$msg);
        }
        if ($r->status() === 404) {
            throw new RuntimeException('El modelo «'.self::modelo().'» no existe en Gemini. Cámbielo en Conectar Gemini.');
        }
        if (!$r->successful()) {
            throw new RuntimeException('Gemini no respondió (error '.$r->status().'). Intente más tarde.');
        }
        $partes = $r->json('candidates.0.content.parts') ?? [];
        $texto = trim(implode('', array_map(fn ($p) => $p['text'] ?? '', $partes)));
        if ($texto === '') {
            $motivo = $r->json('candidates.0.finishReason') ?: $r->json('promptFeedback.blockReason');
            throw new RuntimeException('Gemini no devolvió texto'.($motivo ? ' ('.$motivo.')' : '').'. Reformule el tema e intente de nuevo.');
        }

        return $texto;
    }
}
