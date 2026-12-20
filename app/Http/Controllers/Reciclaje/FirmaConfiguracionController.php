<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\FirmaConfiguracion;
use App\Models\Reciclaje\Personal;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FirmaConfiguracionController extends Controller
{
    public function index()
    {
        $definiciones = FirmaConfiguracion::definiciones();
        $actuales = FirmaConfiguracion::pluck('personal_id', 'campo')->all();
        $personalPorCargo = [];
        foreach ($definiciones as $modulo) {
            foreach ($modulo['campos'] as $campo) {
                $cargo = $campo['cargo'] ?? null;
                $clave = $cargo ?: '__cualquiera__';
                if (!array_key_exists($clave, $personalPorCargo)) {
                    $consulta = Personal::query()->where('activo', true)->orderBy('nombre');
                    $lista = $cargo ? $consulta->conCargo($cargo)->get() : $consulta->get()->filter(fn ($p) => count($p->cargos()) > 0)->values();
                    $personalPorCargo[$clave] = $lista;
                }
            }
        }
        return view('reciclaje.firmas.index', compact('definiciones', 'actuales', 'personalPorCargo'));
    }

    public function update(Request $request)
    {
        $definiciones = FirmaConfiguracion::definiciones();
        // Certificado ya no usa nombres predeterminados; limpia configuraciones antiguas.
        FirmaConfiguracion::where('modulo', 'certificado')->delete();
        $permitidos = [];
        foreach ($definiciones as $modulo => $config) {
            foreach ($config['campos'] as $campo => $meta) {
                $permitidos["firmas.$modulo.$campo"] = 'nullable|integer|exists:rec_personal,id,cyber_id,'.\App\Support\Reciclaje::negocioId();
            }
        }
        $request->validate($permitidos);

        foreach ($definiciones as $modulo => $config) {
            foreach ($config['campos'] as $campo => $meta) {
                $id = $request->input("firmas.$modulo.$campo");
                if ($id) {
                    $persona = Personal::whereKey($id)->where('activo', true)->first();
                    $cargo = $meta['cargo'] ?? null;
                    if (!$persona) {
                        throw ValidationException::withMessages([
                            "firmas.$modulo.$campo" => 'Seleccione una persona activa.',
                        ]);
                    }
                    if ($cargo && !$persona->tieneCargo($cargo)) {
                        throw ValidationException::withMessages([
                            "firmas.$modulo.$campo" => 'La persona seleccionada no tiene el cargo requerido: '.(Personal::puestos()[$cargo] ?? $cargo).'.',
                        ]);
                    }
                    if (!$cargo && count($persona->cargos()) === 0) {
                        throw ValidationException::withMessages([
                            "firmas.$modulo.$campo" => 'La persona seleccionada debe tener al menos un cargo asignado en Personal.',
                        ]);
                    }
                }
                FirmaConfiguracion::updateOrCreate(
                    ['modulo' => $modulo, 'campo' => $campo],
                    ['personal_id' => $id ?: null]
                );
            }
        }

        return back()->with('ok', 'Firmas predeterminadas actualizadas. Los documentos nuevos usarán estas selecciones y seguirán siendo editables.');
    }
}
