<?php

use App\Http\Controllers\HerramientasPdfController as C;
use App\Http\Middleware\AccesoPdf;
use Illuminate\Support\Facades\Route;

// Herramientas PDF (solo admin, salvo que él las habilite para negocios y clientes).
Route::prefix('herramientas-pdf')->name('pdf.')->middleware(AccesoPdf::class)->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::post('acceso', [C::class, 'acceso'])->name('acceso')->middleware('rol:admin');
    Route::get('editor', [C::class, 'editor'])->name('editor');
    Route::post('trabajos', [C::class, 'crear'])->name('crear')->middleware('throttle:30,1,micv-pdf-crear-');
    Route::get('trabajos/{trabajo}', [C::class, 'estado'])->name('estado');
    Route::post('trabajos/{trabajo}/archivos', [C::class, 'subir'])->name('subir')->middleware('throttle:120,1,micv-pdf-subir-');
    Route::delete('trabajos/{trabajo}/archivos/{archivo}', [C::class, 'quitar'])->name('quitar');
    Route::get('trabajos/{trabajo}/vista/{imagen}', [C::class, 'vista'])->name('vista');
    Route::get('trabajos/{trabajo}/archivos/{archivo}/pagina/{n}', [C::class, 'pagina'])->name('pagina')->whereNumber('n')->middleware('throttle:240,1,micv-pdf-pagina-');
    Route::post('trabajos/{trabajo}/procesar', [C::class, 'procesar'])->name('procesar')->middleware('throttle:30,1,micv-pdf-procesar-');
    Route::get('trabajos/{trabajo}/resultado/{corrida}/{archivo}', [C::class, 'descargar'])->name('descargar');
    Route::post('trabajos/{trabajo}/resultado/{corrida}/{archivo}/editar', [C::class, 'seguir'])->name('seguir');
    Route::get('{clave}', [C::class, 'herramienta'])->name('herramienta');
});
