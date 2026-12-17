<?php

use App\Http\Controllers\DriverController as C;
use App\Http\Middleware\AccesoDriver;
use Illuminate\Support\Facades\Route;

// Driver: unidad de archivos del administrador; los demás ven lo que él les comparte.
Route::prefix('driver')->name('driver.')->middleware(AccesoDriver::class)->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::prefix('api')->group(function () {
        Route::get('lista', [C::class, 'listar'])->name('lista');
        Route::get('items/{item}', [C::class, 'detalle'])->name('detalle');
        Route::get('items/{item}/estado', [C::class, 'estado'])->name('estado');
        Route::patch('items/{item}', [C::class, 'actualizar'])->name('actualizar');
        Route::post('carpetas', [C::class, 'crearCarpeta'])->name('carpeta');
        Route::post('subidas', [C::class, 'iniciarSubida'])->name('subida')->middleware('throttle:600,1,micv-driver-subida-');
        Route::get('subidas/{subida}', [C::class, 'estadoSubida'])->name('subida.estado');
        Route::post('subidas/{subida}/trozo', [C::class, 'trozo'])->name('subida.trozo')->middleware('throttle:3000,1,micv-driver-trozo-');
        Route::post('subidas/{subida}/terminar', [C::class, 'terminarSubida'])->name('subida.terminar');
        Route::delete('subidas/{subida}', [C::class, 'cancelarSubida'])->name('subida.cancelar');
        Route::post('mover', [C::class, 'mover'])->name('mover');
        Route::post('copiar', [C::class, 'copiar'])->name('copiar');
        Route::post('papelera', [C::class, 'papelera'])->name('papelera');
        Route::post('restaurar', [C::class, 'restaurar'])->name('restaurar');
        Route::post('eliminar', [C::class, 'eliminar'])->name('eliminar');
        Route::post('vaciar', [C::class, 'vaciarPapelera'])->name('vaciar');
        Route::post('items/{item}/versiones/{version}/restaurar', [C::class, 'restaurarVersion'])->name('version.restaurar')->whereNumber('version');
        Route::delete('items/{item}/versiones/{version}', [C::class, 'eliminarVersion'])->name('version.eliminar')->whereNumber('version');
        Route::get('personas', [C::class, 'buscarPersonas'])->name('personas');
        Route::post('items/{item}/compartir', [C::class, 'compartir'])->name('compartir');
        Route::patch('permisos/{permiso}', [C::class, 'actualizarPermiso'])->name('permiso.actualizar');
        Route::delete('permisos/{permiso}', [C::class, 'quitarPermiso'])->name('permiso.quitar');
        Route::post('items/{item}/enlaces', [C::class, 'crearEnlace'])->name('enlace.crear');
        Route::patch('enlaces/{enlace}', [C::class, 'actualizarEnlace'])->name('enlace.actualizar');
        Route::delete('enlaces/{enlace}', [C::class, 'quitarEnlace'])->name('enlace.quitar');
        Route::get('enlaces', [C::class, 'enlaces'])->name('enlaces');
        Route::get('actividad', [C::class, 'actividad'])->name('actividad');
        Route::post('items/{item}/abrir-pdf', [C::class, 'abrirEnPdf'])->name('abrir-pdf');
        Route::post('items/{item}/desde-pdf', [C::class, 'guardarDesdePdf'])->name('desde-pdf');
        Route::post('items/{item}/convertir-pdf', [C::class, 'convertirPdf'])->name('convertir-pdf')->middleware('throttle:30,1,micv-driver-convertir-');
    });
    Route::post('zip', [C::class, 'zip'])->name('zip')->middleware('throttle:30,1,micv-driver-zip-');
    Route::get('archivo/{item}/{accion}', [C::class, 'archivo'])->name('archivo')
        ->whereIn('accion', ['descargar', 'ver', 'medio', 'hls', 'mini', 'previa', 'sprite', 'pagina', 'texto']);
});
