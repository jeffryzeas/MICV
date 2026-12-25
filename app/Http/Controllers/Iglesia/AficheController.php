<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Afiche;
use App\Services\Iglesia\Afiches;
use App\Support\Archivos;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AficheController extends Controller
{
    public function __construct(private Afiches $s)
    {
    }

    public function index()
    {
        return view('iglesia.afiches.index', ['afiches' => Afiche::with('campo')->orderByDesc('updated_at')->paginate(18)]);
    }

    public function create(Request $r)
    {
        $dis = array_key_exists((string) $r->query('diseno'), Afiches::DISENOS) ? $r->query('diseno') : 'amanecer';

        return view('iglesia.afiches.editor', ['x' => new Afiche(['diseno' => $dis, 'formato' => 'cuadrado', 'datos' => ['antetitulo' => 'Gran campaña', 'titulo' => 'Cristo te espera', 'fecha' => now()->addWeeks(2)->toDateString(), 'hora' => '6:00 pm', 'nota' => 'Entrada libre']])]);
    }

    public function edit(Afiche $afiche)
    {
        return view('iglesia.afiches.editor', ['x' => $afiche]);
    }

    private function datos(Request $r, bool $guardar): array
    {
        $reglas = collect(Afiches::CAMPOS)->map(fn ($n, $k) => match ($k) {
            'fecha', 'fecha_fin' => ['nullable', 'date'], 'color', 'color2' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'titulo' => [$guardar ? 'required' : 'nullable', 'string', 'max:'.$n], default => ['nullable', 'string', 'max:'.$n],
        })->all();
        $d = $r->validate($reglas + ['diseno' => ['required', Rule::in(array_keys(Afiches::DISENOS))], 'formato' => ['required', Rule::in(array_keys(Afiches::FORMATOS))], 'foto_data' => ['nullable', 'string', 'max:9000000'], 'quitar_foto' => 'nullable|boolean', 'afiche_id' => 'nullable|integer']);
        $foto = Archivos::desdeDataUri($d['foto_data'] ?? null, 7_000_000);
        if (filled($d['foto_data'] ?? null) && !$foto) {
            throw \Illuminate\Validation\ValidationException::withMessages(['foto_data' => 'La foto no es válida. Use JPG, PNG o WEBP.']);
        }

        return [$d['diseno'], $d['formato'], array_filter(array_intersect_key($d, Afiches::CAMPOS), 'filled'), $foto];
    }

    /** Vista en vivo mientras se escribe. */
    public function vista(Request $r)
    {
        [$dis, $for, $d, $foto] = $this->datos($r, false);
        $x = $r->filled('afiche_id') && !$r->boolean('quitar_foto') ? Afiche::find($r->integer('afiche_id')) : null;

        return response($this->s->html($dis, $for, $d, $foto ? $r->input('foto_data') : $this->s->foto($x)))->header('Cache-Control', 'no-store');
    }

    public function store(Request $r)
    {
        return $this->guardar($r, new Afiche);
    }

    public function update(Request $r, Afiche $afiche)
    {
        return $this->guardar($r, $afiche);
    }

    private function guardar(Request $r, Afiche $x)
    {
        [$dis, $for, $d, $foto] = $this->datos($r, true);
        $vieja = null;
        if ($foto || $r->boolean('quitar_foto')) {
            $vieja = $x->imagen;
            $x->imagen = $foto ? Archivos::guardarBinario($foto[0], 'iglesia/afiches', $foto[1]) : null;
        }
        $x->fill(['nombre' => mb_substr($d['titulo'], 0, 150), 'diseno' => $dis, 'formato' => $for, 'datos' => $d, 'user_id' => $x->user_id ?? $r->user()->id])->save();
        $x->touch();
        Archivos::borrar($vieja);
        Actividad::registrar('iglesia_afiche', $x->nombre);

        return redirect()->route('iglesia.afiches.edit', $x)->with('mensaje', 'Afiche guardado. Ya puede descargarlo.');
    }

    public function destroy(Afiche $afiche)
    {
        $img = $afiche->imagen;
        $afiche->delete();
        Archivos::borrar($img);

        return redirect()->route('iglesia.afiches.index')->with('mensaje', 'Afiche borrado.');
    }

    /** Miniatura de la lista: la misma hoja en un marco pequeño (sin gastar otro navegador). */
    public function miniatura(Afiche $afiche)
    {
        return response($this->s->html($afiche->diseno, $afiche->formato, $afiche->datos, $this->s->foto($afiche)))->header('Cache-Control', 'private, max-age=600');
    }

    public function descargar(Request $r, Afiche $afiche)
    {
        $r->validate(['como' => 'nullable|in:png,pdf', 'formato' => ['nullable', Rule::in(array_keys(Afiches::FORMATOS))]]);
        $for = $r->query('formato', $afiche->formato);
        $html = $this->s->html($afiche->diseno, $for, $afiche->datos, $this->s->foto($afiche));
        $pdf = $r->query('como') === 'pdf';
        $bin = $pdf ? $this->s->pdf($html, $for) : $this->s->png($html, $for);
        $nombre = (Str::slug($afiche->nombre) ?: 'afiche').'-'.$for.($pdf ? '.pdf' : '.png');

        return response($bin, 200, ['Content-Type' => $pdf ? 'application/pdf' : 'image/png', 'Content-Disposition' => 'attachment; filename="'.$nombre.'"', 'Cache-Control' => 'private, no-store']);
    }
}
