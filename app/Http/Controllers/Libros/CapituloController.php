<?php

namespace App\Http\Controllers\Libros;

use App\Http\Controllers\Controller;
use App\Jobs\EscribirCapituloLibro;
use App\Models\Libros\Libro;
use App\Models\Libros\LibroCapitulo;
use App\Services\Libros\Gemini;
use Illuminate\Http\Request;

class CapituloController extends Controller
{
    private function delLibro(Libro $libro, LibroCapitulo $c): void
    {
        abort_unless($c->libro_id === $libro->id, 404);
    }

    public function store(Request $r, Libro $libro)
    {
        $d = $r->validate(['titulo' => 'required|string|max:200', 'resumen' => 'nullable|string|max:1000']);
        LibroCapitulo::create($d + ['libro_id' => $libro->id, 'orden' => (int) $libro->capitulos()->max('orden') + 1]);

        return back()->with('mensaje', 'Capítulo agregado.');
    }

    public function update(Request $r, Libro $libro, LibroCapitulo $capitulo)
    {
        $this->delLibro($libro, $capitulo);
        $d = $r->validate(['titulo' => 'required|string|max:200', 'resumen' => 'nullable|string|max:1000', 'contenido' => 'nullable|string|max:400000']);
        if ($capitulo->estado === 'generando') $capitulo->estado = 'vacio'; // si la edita a mano, se cancela la IA
        $capitulo->fill($d)->save();

        return $r->expectsJson() ? response()->json(['ok' => true, 'palabras' => $capitulo->palabras]) : back()->with('mensaje', 'Capítulo guardado.');
    }

    public function destroy(Libro $libro, LibroCapitulo $capitulo)
    {
        $this->delLibro($libro, $capitulo);
        $capitulo->delete();
        $libro->capitulos()->get()->each(fn ($c, $i) => $c->orden !== $i + 1 ? $c->forceFill(['orden' => $i + 1])->saveQuietly() : null);

        return back()->with('mensaje', 'Capítulo eliminado.');
    }

    public function mover(Request $r, Libro $libro, LibroCapitulo $capitulo)
    {
        $this->delLibro($libro, $capitulo);
        $lista = $libro->capitulos()->get()->values();
        $i = $lista->search(fn ($c) => $c->id === $capitulo->id);
        $j = $r->input('dir') === 'arriba' ? $i - 1 : $i + 1;
        if ($i !== false && isset($lista[$j])) {
            $tmp = $lista[$i]; $lista[$i] = $lista[$j]; $lista[$j] = $tmp;
            $lista->each(fn ($c, $k) => $c->forceFill(['orden' => $k + 1])->saveQuietly());
        }

        return back();
    }

    public function ia(Libro $libro, LibroCapitulo $capitulo)
    {
        $this->delLibro($libro, $capitulo);
        if (!Gemini::configurado()) return back()->with('error', 'Primero conecte Gemini (es gratis): Libros → Conectar Gemini.');
        $capitulo->forceFill(['estado' => 'generando', 'error' => null])->saveQuietly();
        EscribirCapituloLibro::dispatch($capitulo->id);

        return back()->with('mensaje', 'La IA está escribiendo «'.$capitulo->titulo.'». Si ya tenía texto, se reemplaza al terminar.');
    }
}
