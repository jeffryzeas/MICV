<?php

namespace App\Jobs;

use App\Models\Libros\LibroCapitulo;
use App\Services\Libros\LimiteGemini;
use App\Services\Libros\Redactor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Escribe un capítulo con Gemini. Si se llega al límite gratis, espera y vuelve a intentar solo. */
class EscribirCapituloLibro implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;
    public int $timeout = 300;

    public function __construct(public int $capituloId)
    {
        $this->onConnection('libros')->onQueue('libros');
    }

    public function handle(Redactor $redactor): void
    {
        $c = LibroCapitulo::with('libro.capitulos')->find($this->capituloId);
        if (!$c || $c->estado !== 'generando') return; // lo cancelaron o lo editaron a mano
        try {
            $texto = $redactor->capitulo($c->libro, $c);
            $c->forceFill(['contenido' => $texto, 'ia' => true, 'error' => null])->save();
            $c->forceFill(['estado' => 'listo'])->saveQuietly();
            $c->libro->forceFill(['ia_texto' => true])->save();
        } catch (LimiteGemini $e) {
            $c->forceFill(['error' => 'Esperando el límite gratis de Gemini; se reintenta solo…'])->saveQuietly();
            $this->release(70);
        } catch (\Throwable $e) {
            $c->forceFill(['estado' => filled($c->contenido) ? 'listo' : 'error', 'error' => \Illuminate\Support\Str::limit($e->getMessage(), 300)])->saveQuietly();
        }
    }

    public function failed(\Throwable $e): void
    {
        LibroCapitulo::whereKey($this->capituloId)->where('estado', 'generando')->update(['estado' => 'error', 'error' => 'No se pudo escribir: '.\Illuminate\Support\Str::limit($e->getMessage(), 200)]);
    }
}
