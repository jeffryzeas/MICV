<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Auditoria;
use Illuminate\Http\Request;

class AuditoriaController extends Controller
{
    public function index(Request $request)
    {
        $q = Auditoria::orderByDesc('id');

        if ($request->filled('usuario')) {
            $q->where('usuario', 'like', '%' . $request->usuario . '%');
        }
        if ($request->filled('modulo')) {
            $q->where('modulo', $request->modulo);
        }

        $registros = $q->paginate(30)->withQueryString();
        $modulos   = Auditoria::query()->select('modulo')->distinct()->pluck('modulo')->filter();

        return view('reciclaje.auditoria.index', compact('registros', 'modulos'));
    }
}
