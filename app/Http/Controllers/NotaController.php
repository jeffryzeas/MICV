<?php

namespace App\Http\Controllers;

use App\Models\Nota;
use App\Models\User;
use App\Services\CvPdf;
use App\Support\Negocios;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Notas privadas: cada usuario ve solo las suyas (ni el administrador ve las de otros). */
class NotaController extends Controller
{
    private const MAX = 1000;

    public static function zona(User $u): string
    {
        return Negocios::ZONAS[$u->cyber?->pais ?: ($u->cliente?->pais_residencia ?: 'CR')] ?? 'America/Costa_Rica';
    }

    public function index(Request $r)
    {
        $z = self::zona($r->user());
        // La papelera se vacía sola a los 30 días.
        Nota::onlyTrashed()->where('user_id', $r->user()->id)->where('deleted_at', '<', now()->subDays(30))->forceDelete();
        $notas = Nota::withTrashed()->where('user_id', $r->user()->id)->orderByDesc('fijada')->orderByDesc('updated_at')->get();

        return view('notas.index', ['notas' => $notas->map->paraJs($z)->values()]);
    }

    public function guardar(Request $r)
    {
        abort_if(Nota::withTrashed()->where('user_id', $r->user()->id)->count() >= self::MAX, 422, 'Llegó al máximo de '.self::MAX.' notas. Borre las que ya no use.');
        $n = Nota::create($this->datos($r) + ['user_id' => $r->user()->id]);

        return response()->json(['ok' => true, 'nota' => $n->refresh()->paraJs(self::zona($r->user()))], 201);
    }

    public function actualizar(Request $r, int $nota)
    {
        $n = $this->mia($r, $nota);
        $n->update($this->datos($r, $n));

        return response()->json(['ok' => true, 'nota' => $n->refresh()->paraJs(self::zona($r->user()))]);
    }

    /** Fijar, archivar, color, recordatorio visto… sin mandar el texto. */
    public function marcar(Request $r, int $nota)
    {
        $n = $this->mia($r, $nota);
        $d = $r->validate(['fijada' => 'sometimes|boolean', 'archivada' => 'sometimes|boolean', 'visto' => 'sometimes|boolean',
            'color' => ['sometimes', Rule::in(Nota::COLORES)], 'hecho' => 'sometimes|integer|min:0|max:300']);
        if (isset($d['visto'])) {
            $d['recordada_en'] = now();
        }
        if (isset($d['hecho'])) {
            $lista = $n->lista ?: [];
            abort_unless(isset($lista[$d['hecho']]), 422);
            $lista[$d['hecho']]['ok'] = !$lista[$d['hecho']]['ok'];
            $n->lista = $lista;
        }
        unset($d['visto'], $d['hecho']);
        $n->timestamps = false; // marcar no cambia la fecha de edición
        $n->fill($d)->save();
        $n->timestamps = true;

        return response()->json(['ok' => true, 'nota' => $n->refresh()->paraJs(self::zona($r->user()))]);
    }

    public function borrar(Request $r, int $nota)
    {
        $n = $this->mia($r, $nota, true);
        $n->trashed() ? $n->forceDelete() : $n->delete();

        return response()->json(['ok' => true, 'nota' => $n->exists ? $n->paraJs(self::zona($r->user())) : null]);
    }

    public function restaurar(Request $r, int $nota)
    {
        $n = $this->mia($r, $nota, true);
        $n->restore();

        return response()->json(['ok' => true, 'nota' => $n->paraJs(self::zona($r->user()))]);
    }

    public function pdf(Request $r, int $nota)
    {
        $n = $this->mia($r, $nota);
        $pdf = CvPdf::desdeHtml(view('notas.pdf', ['n' => $n])->render());

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="nota-'.$n->id.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    private function mia(Request $r, int $id, bool $papelera = false): Nota
    {
        return Nota::when($papelera, fn ($q) => $q->withTrashed())->where('user_id', $r->user()->id)->findOrFail($id);
    }

    private function datos(Request $r, ?Nota $n = null): array
    {
        $d = $r->validate([
            'titulo' => 'nullable|string|max:200', 'texto' => 'nullable|string|max:50000', 'etiqueta' => 'nullable|string|max:40',
            'color' => ['nullable', Rule::in(Nota::COLORES)], 'fijada' => 'nullable|boolean', 'recordar' => 'nullable|date_format:Y-m-d\TH:i',
            'lista' => 'nullable|array|max:300', 'lista.*.t' => 'nullable|string|max:500', 'lista.*.ok' => 'nullable|boolean',
        ]);
        $lista = array_values(array_filter(array_map(fn ($x) => ['t' => trim((string) ($x['t'] ?? '')), 'ok' => (bool) ($x['ok'] ?? false)], $d['lista'] ?? []), fn ($x) => $x['t'] !== ''));
        abort_if(blank($d['titulo'] ?? null) && blank($d['texto'] ?? null) && !$lista, 422, 'Escriba algo en la nota.');
        $recordar = filled($d['recordar'] ?? null) ? Carbon::createFromFormat('Y-m-d\TH:i', $d['recordar'], self::zona($r->user()))->utc() : null;
        // Si se cambia la hora, el recordatorio vuelve a avisar.
        $igual = $n && $recordar && $n->recordar_en && $recordar->isSameMinute($n->recordar_en);

        return ['titulo' => $d['titulo'] ?? null, 'texto' => $d['texto'] ?? null, 'lista' => $lista ?: null, 'etiqueta' => $d['etiqueta'] ?? null,
            'color' => $d['color'] ?? 'blanco', 'fijada' => (bool) ($d['fijada'] ?? false), 'recordar_en' => $recordar, 'recordada_en' => $igual ? $n->recordada_en : null];
    }
}
