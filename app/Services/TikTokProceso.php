<?php
namespace App\Services;

use Symfony\Component\Process\Process;

class TikTokProceso
{
    public function crear(string $usuario, ?string $salaPublica = null): Process
    {
        $args = [config('tiktok.python'), '-u', resource_path('tiktok/capturar.py'), $usuario];
        if ($salaPublica !== null) {
            $args = array_merge($args, ['--sala-publica', $salaPublica]);
        }
        $p = new Process($args, base_path(), self::entorno(['PYTHONUNBUFFERED' => '1']));
        $p->setTimeout(null);

        return $p;
    }

    /** Variables para los scripts de TikTok: la clave de firma solo viaja si está configurada. */
    public static function entorno(array $extra = []): array
    {
        $clave = config('tiktok.sign_api_key');
        $proxy = config('tiktok.proxy');

        return $extra
            + (is_string($clave) && $clave !== '' ? ['SIGN_API_KEY' => $clave] : [])
            + (is_string($proxy) && $proxy !== '' ? ['TIKTOK_PROXY' => $proxy] : []);
    }
}
