<?php

use App\Http\Controllers\Iglesia\ActaController;
use App\Http\Controllers\Iglesia\AficheController;
use App\Http\Controllers\Iglesia\CeremoniaController;
use App\Http\Controllers\Iglesia\DocumentoController;
use App\Http\Controllers\Iglesia\FinanzasController;
use App\Http\Controllers\Iglesia\InicioController;
use App\Http\Controllers\Iglesia\MiembroController;
use App\Http\Controllers\Iglesia\NinoController;
use App\Http\Controllers\Iglesia\OrganizacionController;
use Illuminate\Support\Facades\Route;

// Módulos de iglesia evangélica. Cada iglesia es un negocio; un usuario de campo ve solo su campo.
Route::prefix('iglesia')->name('iglesia.')->middleware('rol:admin,cyber')->group(function () {
    Route::get('/', [InicioController::class, 'index'])->name('inicio')->middleware('iglesia');
    Route::get('negocio/{cyber}', [InicioController::class, 'negocio'])->name('negocio')->middleware('rol:admin');
    Route::get('cumpleanos', [InicioController::class, 'cumpleanos'])->name('cumpleanos')->middleware('iglesia:igl_cumpleanos');
    Route::get('reportes', [InicioController::class, 'reportes'])->name('reportes')->middleware('iglesia:igl_reportes');
    Route::get('datos', [InicioController::class, 'perfil'])->name('perfil')->middleware('iglesia:igl_perfil');
    Route::put('datos', [InicioController::class, 'guardarPerfil'])->name('perfil.guardar')->middleware('iglesia:igl_perfil');

    // Buscador de personas: lo usan varios módulos.
    Route::get('buscar-miembro', [MiembroController::class, 'buscar'])->name('miembros.buscar')
        ->middleware('iglesia:igl_miembros,igl_directivas,igl_campos,igl_finanzas,igl_ceremonias,igl_documentos,igl_actas');

    Route::middleware('iglesia:igl_miembros')->controller(MiembroController::class)->name('miembros.')->group(function () {
        Route::get('miembros', 'index')->name('index');
        Route::get('miembros/exportar', 'exportar')->name('exportar')->middleware('throttle:20,1');
        Route::get('miembros/nuevo', 'create')->name('create');
        Route::post('miembros', 'store')->name('store');
        Route::get('miembros/{miembro}', 'show')->name('show');
        Route::get('miembros/{miembro}/editar', 'edit')->name('edit');
        Route::put('miembros/{miembro}', 'update')->name('update');
        Route::delete('miembros/{miembro}', 'destroy')->name('destroy');
        Route::post('miembros/{miembro}/historial', 'hecho')->name('hecho');
        Route::delete('miembros/{miembro}/historial/{hecho}', 'borrarHecho')->name('hecho.borrar')->whereNumber('hecho');
        Route::post('miembros/{miembro}/mi-cv', 'micv')->name('micv');
        Route::get('miembros/{miembro}/ficha.pdf', 'ficha')->name('ficha')->middleware('throttle:40,1');
    });
    Route::get('miembros/{miembro}/foto', [MiembroController::class, 'foto'])->name('miembros.foto')->middleware('iglesia:igl_miembros,igl_directivas,igl_campos,igl_cumpleanos,igl_finanzas');

    Route::middleware('iglesia:igl_directivas')->controller(OrganizacionController::class)->group(function () {
        Route::get('directivas', 'directivas')->name('directivas.index');
        Route::post('directivas', 'guardarDirectiva')->name('directivas.store');
        Route::put('directivas/{directiva}', 'guardarDirectiva')->name('directivas.update');
        Route::delete('directivas/{directiva}', 'borrarDirectiva')->name('directivas.destroy');
        Route::post('directivas/{directiva}/miembros', 'agregarIntegrante')->name('directivas.agregar');
        Route::delete('directivas/{directiva}/miembros/{miembro}', 'quitarIntegrante')->name('directivas.quitar');
        Route::post('cargos', 'darCargo')->name('cargos.store');
        Route::post('cargos/{cargo}/terminar', 'terminarCargo')->name('cargos.terminar');
    });
    Route::middleware('iglesia:igl_campos')->controller(OrganizacionController::class)->name('campos.')->group(function () {
        Route::get('campos', 'campos')->name('index');
        Route::post('campos', 'guardarCampo')->name('store');
        Route::get('campos/{campo}', 'campo')->name('show');
        Route::put('campos/{campo}', 'guardarCampo')->name('update');
        Route::delete('campos/{campo}', 'borrarCampo')->name('destroy');
        Route::post('campos/{campo}/usuarios', 'usuarioCampo')->name('usuario');
        Route::delete('campos/{campo}/usuarios/{usuario}', 'quitarUsuario')->name('usuario.quitar');
    });

    Route::middleware('iglesia:igl_finanzas')->controller(FinanzasController::class)->name('finanzas.')->group(function () {
        Route::get('finanzas', 'index')->name('index');
        Route::post('finanzas', 'store')->name('store')->middleware('throttle:60,1');
        Route::get('finanzas/exportar', 'exportar')->name('exportar')->middleware('throttle:20,1');
        Route::get('finanzas/{movimiento}/recibo.pdf', 'recibo')->name('recibo')->middleware('throttle:40,1');
        Route::post('finanzas/{movimiento}/anular', 'anular')->name('anular');
    });

    Route::resource('ceremonias', CeremoniaController::class)->except('show')->middleware('iglesia:igl_ceremonias');

    Route::middleware('iglesia:igl_ninos')->controller(NinoController::class)->group(function () {
        Route::post('clases', 'guardarClase')->name('clases.store');
        Route::put('clases/{clase}', 'guardarClase')->name('clases.update');
        Route::get('clases/{clase}/asistencia', 'asistencia')->name('clases.asistencia');
        Route::post('clases/{clase}/asistencia', 'guardarAsistencia')->name('clases.asistencia.guardar');
        Route::get('ninos/{nino}/foto', 'foto')->name('ninos.foto');
        Route::get('ninos/{nino}/ficha.pdf', 'pdf')->name('ninos.pdf')->middleware('throttle:40,1');
        Route::post('ninos/{nino}/seguimiento', 'seguimiento')->name('ninos.seguimiento');
    });
    Route::resource('ninos', NinoController::class)->parameters(['ninos' => 'nino'])->middleware('iglesia:igl_ninos');

    Route::middleware('iglesia:igl_documentos')->controller(DocumentoController::class)->name('documentos.')->group(function () {
        Route::get('documentos', 'index')->name('index');
        Route::get('documentos/nuevo', 'create')->name('create');
        Route::post('documentos/texto', 'texto')->name('texto')->middleware('throttle:120,1');
        Route::post('documentos', 'store')->name('store')->middleware('throttle:60,1');
        Route::get('documentos/{documento}', 'show')->name('show');
        Route::get('documentos/{documento}/archivo.pdf', 'pdf')->name('pdf')->middleware('throttle:40,1');
        Route::post('documentos/{documento}/anular', 'anular')->name('anular');
    });

    Route::get('actas/{acta}/acta.pdf', [ActaController::class, 'pdf'])->name('actas.pdf')->middleware(['iglesia:igl_actas', 'throttle:40,1']);
    Route::resource('actas', ActaController::class)->except('show')->middleware('iglesia:igl_actas');

    Route::middleware('iglesia:igl_afiches')->controller(AficheController::class)->name('afiches.')->group(function () {
        Route::get('afiches', 'index')->name('index');
        Route::get('afiches/nuevo', 'create')->name('create');
        Route::post('afiches/vista', 'vista')->name('vista')->middleware('throttle:240,1');
        Route::post('afiches', 'store')->name('store');
        Route::get('afiches/{afiche}', 'edit')->name('edit');
        Route::put('afiches/{afiche}', 'update')->name('update');
        Route::delete('afiches/{afiche}', 'destroy')->name('destroy');
        Route::get('afiches/{afiche}/mini', 'miniatura')->name('mini');
        Route::get('afiches/{afiche}/descargar', 'descargar')->name('descargar')->middleware('throttle:20,1');
    });
});
