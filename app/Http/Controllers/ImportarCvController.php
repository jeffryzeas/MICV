<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\CvImportacion;
use App\Services\ImportarCv\Importador;
use App\Services\ImportarCv\Lector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Importar CV en PDF o imagen (PNG/JPG) y convertirlos en clientes. */
class ImportarCvController extends Controller
{
    private function permiso(Request $r): void
    {
        $u = $r->user();
        abort_unless($u->esAdmin() || ($u->esCyber() && $u->tienePermiso('clientes.editar')), 403);
    }

    private function registro(Request $r, string $id): CvImportacion
    {
        $this->permiso($r);

        return CvImportacion::de($r->user())->findOrFail($id);
    }

    public function index(Request $r)
    {
        $this->permiso($r);
        $base = CvImportacion::de($r->user())->with('cliente');

        return view('clientes.importar', [
            'pendientes' => (clone $base)->where('estado', 'revisar')->whereNull('atendida_en')->latest()->limit(100)->get(),
            'recientes' => (clone $base)->where(fn ($q) => $q->where('estado', '!=', 'revisar')->orWhereNotNull('atendida_en'))->latest()->limit(30)->get(),
            'faltanProgramas' => Lector::faltantes(),
        ]);
    }

    /** Un archivo por petición: la pantalla los manda uno tras otro y muestra el avance. */
    public function procesar(Request $r, Importador $importador)
    {
        $this->permiso($r);
        $r->validate(['archivo' => ['required', 'file', 'max:20480', 'mimes:pdf,png,jpg,jpeg,webp', 'mimetypes:application/pdf,image/png,image/jpeg,image/webp']], [
            'archivo.mimes' => 'Solo se aceptan PDF o imágenes (PNG, JPG).',
            'archivo.mimetypes' => 'Solo se aceptan PDF o imágenes (PNG, JPG).',
            'archivo.max' => 'El archivo pesa más de 20 MB.',
        ]);
        @set_time_limit(240);
        try {
            $i = $importador->importar($r->file('archivo'), $r->user());
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'estado' => $i->estado,
            'nombre' => $i->nombre,
            'faltan' => $i->faltan ?? [],
            'metodo' => $i->metodo,
            'url' => match ($i->estado) {
                'revisar' => route('clientes.importar.completar', $i->id),
                default => $i->cliente && $i->cliente->esVisiblePara($r->user()) ? route('clientes.show', $i->cliente_id) : null,
            },
        ]);
    }

    public function completar(Request $r, string $id)
    {
        $i = $this->registro($r, $id);
        abort_unless($i->pendiente(), 409, 'Este CV ya fue revisado.');

        return redirect()->route('clientes.create', ['importacion' => $i->id]);
    }

    public function descartar(Request $r, string $id)
    {
        $i = $this->registro($r, $id);
        $i->delete();
        Actividad::registrar('cv_importar_descartar', $i->archivo);

        return back()->with('mensaje', 'Se descartó el CV importado.');
    }

    public function foto(Request $r, string $id)
    {
        $i = $this->registro($r, $id);
        abort_unless($i->foto && Storage::disk('local')->exists($i->foto), 404);

        return response()->file(Storage::disk('local')->path($i->foto), ['Cache-Control' => 'private, no-store'])->setPrivate();
    }
}
