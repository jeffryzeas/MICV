<?php

namespace App\Console\Commands;

use App\Services\TikTokFotos;
use Illuminate\Console\Command;

class TikTokFotosUnificar extends Command
{
    protected $signature = 'micv:tiktok-fotos-unificar {--simular : Solo muestra lo que haría, sin borrar nada}';

    protected $description = 'Deja una sola foto de perfil por usuario de TikTok y borra las copias repetidas';

    public function handle(TikTokFotos $fotos): int
    {
        $simular = (bool) $this->option('simular');
        $this->info($simular ? 'Simulación: no se borrará nada.' : 'Unificando fotos de perfil de TikTok…');

        $r = $fotos->unificar($simular);

        $this->table(['Usuarios', 'Fotos conservadas', 'Copias repetidas', 'Fotos sin uso', 'Espacio liberado'], [[
            $r['usuarios'], $r['conservadas'], $r['borradas'], $r['huerfanas'], $this->tamano($r['bytes_liberados']),
        ]]);
        $this->info($simular ? 'Ejecute sin --simular para aplicar.' : 'Listo: ahora hay una foto por usuario. Los comentarios apuntan a esa foto.');

        return self::SUCCESS;
    }

    private function tamano(int $bytes): string
    {
        foreach (['B', 'KB', 'MB', 'GB'] as $u) {
            if ($bytes < 1024 || $u === 'GB') {
                return round($bytes, 1) . ' ' . $u;
            }
            $bytes /= 1024;
        }

        return '';
    }
}
