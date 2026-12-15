<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Plantilla;
use App\Services\WhatsApp\Mensajeria;
use App\Services\WhatsApp\Plantillas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class PlantillaController extends Controller
{
    public function index()
    {
        return view('whatsapp.plantillas', [
            'cuenta' => Cuenta::actual(),
            'plantillas' => Plantilla::orderByRaw("CASE estado WHEN 'APPROVED' THEN 0 WHEN 'PENDING' THEN 1 ELSE 2 END")->orderBy('nombre')->get(),
            'variables' => Mensajeria::VARIABLES,
            'idiomas' => Plantillas::IDIOMAS,
        ]);
    }

    public function sincronizar(Plantillas $p)
    {
        try {
            $n = $p->sincronizar();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('mensaje', "Plantillas al día ({$n}).");
    }

    public function store(Request $r, Plantillas $p)
    {
        $d = $r->validate([
            'nombre' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9_]+$/'],
            'idioma' => ['required', Rule::in(array_keys(Plantillas::IDIOMAS))],
            'categoria' => 'required|in:UTILITY,MARKETING',
            'encabezado' => 'required|in:NONE,TEXT,DOCUMENT,IMAGE',
            'encabezado_texto' => 'nullable|required_if:encabezado,TEXT|string|max:60',
            'ejemplo_archivo' => 'nullable|required_if:encabezado,DOCUMENT,IMAGE|file|max:5120|mimes:pdf,jpg,jpeg,png',
            'cuerpo' => 'required|string|max:1024',
            'pie' => 'nullable|string|max:60',
            'variables' => 'nullable|array',
            'variables.*' => ['nullable', Rule::in(array_keys(Mensajeria::VARIABLES))],
            'ejemplos' => 'nullable|array',
            'ejemplos.*' => 'nullable|string|max:200',
            'respuestas' => 'nullable|array|max:3',
            'respuestas.*' => 'nullable|string|max:25',
            'boton_url_texto' => 'nullable|string|max:25',
            'boton_url' => 'nullable|required_with:boton_url_texto|url:https|max:2000',
        ], [
            'nombre.regex' => 'El nombre: solo minúsculas, números y guion bajo (ej.: cv_listo).',
            'encabezado_texto.required_if' => 'Escriba el texto del encabezado.',
            'ejemplo_archivo.required_if' => 'Meta pide un archivo de ejemplo para el encabezado.',
        ]);
        try {
            $p->crear($d, $r->file('ejemplo_archivo'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['cuerpo' => $e->getMessage()])->withInput();
        }

        return back()->with('mensaje', 'Plantilla enviada a Meta para revisión. Normalmente se aprueba en minutos.');
    }

    public function variables(Request $r, Plantilla $plantilla)
    {
        $d = $r->validate(['variables' => 'nullable|array', 'variables.*' => ['nullable', Rule::in(array_keys(Mensajeria::VARIABLES))]]);
        $plantilla->update(['variables' => array_filter($d['variables'] ?? [])]);

        return back()->with('mensaje', 'Datos automáticos de «'.$plantilla->nombre.'» guardados.');
    }

    public function destroy(Plantilla $plantilla, Plantillas $p)
    {
        try {
            $p->borrar($plantilla);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('mensaje', 'Plantilla borrada.');
    }
}
