<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\PerfilNegocio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PerfilNegocioController extends Controller
{
    public function edit()
    {
        $perfil = PerfilNegocio::firstOrCreate([], PerfilNegocio::inicial());
        return view('reciclaje.perfil.edit', compact('perfil'));
    }

    public function update(Request $request)
    {
        $perfil = PerfilNegocio::firstOrCreate([], PerfilNegocio::inicial());

        $data = $request->validate([
            'nombre'           => 'required|string|max:255',
            'id_pyme'          => 'nullable|string|max:50',
            'direccion'        => 'nullable|string|max:255',
            'telefono'         => 'nullable|string|max:50',
            'email'            => 'nullable|email|max:255',
            'frase_pdf'        => 'nullable|string|max:500',
            'color_primario'   => 'nullable|string|max:20',
            'color_secundario' => 'nullable|string|max:20',
            'logo'             => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'logo_pyme'        => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
        ]);

        foreach (['logo', 'logo_pyme'] as $campo) {
            if ($request->hasFile($campo)) {
                if ($perfil->$campo) {
                    Storage::disk('local')->delete($perfil->$campo);
                }
                // Privado (no en la carpeta pública): se muestra incrustado en pantalla y en los PDF.
                $data[$campo] = $request->file($campo)->store('reciclaje/'.$perfil->cyber_id.'/perfil', 'local');
            } else {
                unset($data[$campo]);
            }
        }

        $perfil->update($data);

        return redirect()->route('reciclaje.perfil.edit')->with('ok', 'Perfil del negocio actualizado.');
    }
}
