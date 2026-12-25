<?php

use App\Http\Controllers\Iglesia\ActaController;
use App\Http\Controllers\Iglesia\AficheController;
use App\Http\Controllers\Iglesia\AsistenciaController;
use App\Http\Controllers\Iglesia\CeremoniaController;
use App\Http\Controllers\Iglesia\DocumentoController;
use App\Http\Controllers\Iglesia\FinanzasController;
use App\Http\Controllers\Iglesia\InicioController;
use App\Http\Controllers\Iglesia\InventarioController;
use App\Http\Controllers\Iglesia\MiembroController;
use App\Http\Controllers\Iglesia\NinoController;
use App\Http\Controllers\Iglesia\OrganizacionController;
use App\Http\Controllers\Iglesia\RecaudoController;
use App\Http\Controllers\Iglesia\RolController;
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
    Route::post('documento', [MiembroController::class, 'documento'])->name('documento')->middleware(['iglesia:igl_miembros,igl_ninos,igl_campos', 'throttle:60,1']);
    Route::get('buscar-miembro', [MiembroController::class, 'buscar'])->name('miembros.buscar')
        ->middleware('iglesia:igl_miembros,igl_directivas,igl_campos,igl_finanzas,igl_ceremonias,igl_documentos,igl_actas,igl_roles,igl_recaudos,igl_inventario');

    Route::middleware('iglesia:igl_miembros')->controller(MiembroController::class)->name('miembros.')->group(function () {
        Route::get('miembros', 'index')->name('index');
        Route::get('miembros/exportar', 'exportar')->name('exportar')->middleware('throttle:20,1');
        Route::get('miembros/registrar', 'elegir')->name('elegir');
        Route::get('miembros/movimientos', 'movimientos')->name('movimientos');
        Route::get('miembros/nuevo', 'create')->name('create');
        Route::post('miembros', 'store')->name('store');
        Route::get('miembros/{miembro}', 'show')->name('show');
        Route::get('miembros/{miembro}/editar', 'edit')->name('edit');
        Route::put('miembros/{miembro}', 'update')->name('update');
        Route::delete('miembros/{miembro}', 'destroy')->name('destroy');
        Route::post('miembros/{miembro}/historial', 'hecho')->name('hecho');
        Route::delete('miembros/{miembro}/historial/{hecho}', 'borrarHecho')->name('hecho.borrar')->whereNumber('hecho');
        Route::post('miembros/{miembro}/foto', 'guardarFoto')->name('foto.guardar')->middleware('throttle:30,1');
        Route::post('miembros/{miembro}/pastor', 'pastor')->name('pastor');
        Route::get('miembros/{miembro}/ficha.pdf', 'ficha')->name('ficha')->middleware('throttle:40,1');
    });
    Route::get('miembros/{miembro}/foto', [MiembroController::class, 'foto'])->name('miembros.foto')->middleware('iglesia:igl_miembros,igl_directivas,igl_campos,igl_cumpleanos,igl_finanzas,igl_asistencia,igl_roles,igl_recaudos,igl_inventario');

    Route::middleware('iglesia:igl_directivas')->controller(OrganizacionController::class)->group(function () {
        Route::get('directivas', 'directivas')->name('directivas.index');
        Route::get('directivas/nueva', 'formDirectiva')->name('directivas.create');
        Route::post('directivas', 'guardarDirectiva')->name('directivas.store');
        Route::get('directivas/{directiva}', 'directiva')->name('directivas.show')->whereNumber('directiva');
        Route::get('directivas/{directiva}/editar', 'formDirectiva')->name('directivas.edit');
        Route::put('directivas/{directiva}', 'guardarDirectiva')->name('directivas.update');
        Route::delete('directivas/{directiva}', 'borrarDirectiva')->name('directivas.destroy');
        Route::post('directivas/{directiva}/miembros', 'agregarIntegrante')->name('directivas.agregar');
        Route::delete('directivas/{directiva}/miembros/{miembro}', 'quitarIntegrante')->name('directivas.quitar');
        Route::post('directivas/{directiva}/usuarios', 'usuarioDirectiva')->name('directivas.usuario');
        Route::delete('directivas/{directiva}/usuarios/{usuario}', 'quitarUsuarioDirectiva')->name('directivas.usuario.quitar');
        Route::get('cargos/nuevo', 'formCargo')->name('cargos.create');
        Route::post('cargos', 'darCargo')->name('cargos.store');
        Route::post('cargos/{cargo}/terminar', 'terminarCargo')->name('cargos.terminar');
    });
    Route::middleware('iglesia:igl_campos')->controller(OrganizacionController::class)->name('campos.')->group(function () {
        Route::get('campos', 'campos')->name('index');
        Route::get('campos/nuevo', 'formCampo')->name('create');
        Route::post('campos', 'guardarCampo')->name('store');
        Route::get('campos/{campo}', 'campo')->name('show')->whereNumber('campo');
        Route::get('campos/{campo}/editar', 'formCampo')->name('edit');
        Route::get('campos/{campo}/obrero', 'formObrero')->name('obrero');
        Route::post('campos/{campo}/obrero', 'guardarObrero')->name('obrero.guardar');
        Route::put('campos/{campo}', 'guardarCampo')->name('update');
        Route::delete('campos/{campo}', 'borrarCampo')->name('destroy');
        Route::post('campos/{campo}/usuarios', 'usuarioCampo')->name('usuario');
        Route::delete('campos/{campo}/usuarios/{usuario}', 'quitarUsuario')->name('usuario.quitar');
    });

    Route::middleware('iglesia:igl_finanzas')->controller(FinanzasController::class)->name('finanzas.')->group(function () {
        $clases = 'ingresos|gastos|entregas|materiales';
        Route::get('finanzas', 'index')->name('index');
        Route::post('finanzas', 'store')->name('store')->middleware('throttle:60,1');
        Route::get('finanzas/exportar', 'exportar')->name('exportar')->middleware('throttle:20,1');
        Route::get('finanzas/{clase}', 'lista')->name('lista')->where('clase', $clases);
        Route::get('finanzas/{clase}/nuevo', 'create')->name('create')->where('clase', $clases);
        Route::get('finanzas/{movimiento}', 'show')->name('show')->whereNumber('movimiento');
        Route::get('finanzas/{movimiento}/comprobante', 'comprobante')->name('comprobante')->whereNumber('movimiento');
        Route::get('finanzas/{movimiento}/recibo.pdf', 'recibo')->name('recibo')->middleware('throttle:40,1');
        Route::post('finanzas/{movimiento}/anular', 'anular')->name('anular');
    });
    Route::middleware('iglesia:igl_recaudos')->group(function () {
        Route::resource('recaudos', RecaudoController::class);
        Route::post('recaudos/{recaudo}/aportes', [RecaudoController::class, 'aportar'])->name('recaudos.aportar')->middleware('throttle:60,1');
        Route::post('recaudos/{recaudo}/cerrar', [RecaudoController::class, 'cerrar'])->name('recaudos.cerrar');
    });
    Route::middleware('iglesia:igl_inventario')->group(function () {
        Route::resource('inventario', InventarioController::class)->parameters(['inventario' => 'bien'])->except('destroy');
        Route::get('inventario/{bien}/foto', [InventarioController::class, 'foto'])->name('inventario.foto');
        Route::post('inventario/{bien}/baja', [InventarioController::class, 'baja'])->name('inventario.baja');
    });

    // Cada domingo
    Route::resource('asistencia', AsistenciaController::class)->except(['edit', 'update'])->middleware('iglesia:igl_asistencia');
    foreach (['privilegios', 'aseo'] as $ruta) {
        Route::middleware('iglesia:igl_roles')->controller(RolController::class)->prefix($ruta)->name($ruta.'.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('asignar', 'edit')->name('edit');
            Route::post('/', 'store')->name('store');
        });
    }

    Route::get('ceremonias/grupo', [CeremoniaController::class, 'grupo'])->name('ceremonias.grupo')->middleware('iglesia:igl_ceremonias');
    Route::post('ceremonias/grupo', [CeremoniaController::class, 'guardarGrupo'])->name('ceremonias.grupo.guardar')->middleware('iglesia:igl_ceremonias');
    Route::resource('ceremonias', CeremoniaController::class)->middleware('iglesia:igl_ceremonias');

    Route::middleware('iglesia:igl_ninos')->controller(NinoController::class)->group(function () {
        Route::get('clases', 'clases')->name('clases.index');
        Route::get('clases/nueva', 'formClase')->name('clases.create');
        Route::get('clases/{clase}/editar', 'formClase')->name('clases.edit');
        Route::get('ninos/exportar', 'exportar')->name('ninos.exportar')->middleware('throttle:20,1');
        Route::post('ninos/{nino}/foto', 'guardarFoto')->name('ninos.foto.guardar')->middleware('throttle:30,1');
        Route::post('clases', 'guardarClase')->name('clases.store');
        Route::put('clases/{clase}', 'guardarClase')->name('clases.update');
        Route::get('clases/{clase}/asistencia', 'asistencia')->name('clases.asistencia');
        Route::post('clases/{clase}/asistencia', 'guardarAsistencia')->name('clases.asistencia.guardar');
        
        Route::get('ninos/{nino}/ficha.pdf', 'pdf')->name('ninos.pdf')->middleware('throttle:40,1');
        Route::post('ninos/{nino}/seguimiento', 'seguimiento')->name('ninos.seguimiento');
    });
    Route::get('ninos/{nino}/foto', [NinoController::class, 'foto'])->name('ninos.foto')->middleware('iglesia:igl_ninos,igl_asistencia,igl_miembros');
    Route::get('buscar-nino', [NinoController::class, 'buscar'])->name('ninos.buscar')->middleware(['iglesia:igl_ninos,igl_ceremonias', 'throttle:120,1']);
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
