<?php

use App\Http\Controllers\NotaController;
use Illuminate\Support\Facades\Route;

Route::prefix('notas')->name('notas.')->middleware('throttle:240,1,micv-notas-')->controller(NotaController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'guardar')->name('guardar');
    Route::put('{nota}', 'actualizar')->name('actualizar')->whereNumber('nota');
    Route::patch('{nota}', 'marcar')->name('marcar')->whereNumber('nota');
    Route::delete('{nota}', 'borrar')->name('borrar')->whereNumber('nota');
    Route::post('{nota}/restaurar', 'restaurar')->name('restaurar')->whereNumber('nota');
    Route::get('{nota}/pdf', 'pdf')->name('pdf')->whereNumber('nota');
});
