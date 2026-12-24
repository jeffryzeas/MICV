<?php

use App\Http\Controllers\Libros\CapituloController as C;
use App\Http\Controllers\Libros\LibroController as L;
use Illuminate\Support\Facades\Route;

// Libros para Amazon KDP (solo el administrador): escribir con IA o pegar texto, y armar PDF/EPUB listos.
Route::prefix('libros')->name('libros.')->middleware('rol:admin')->group(function () {
    Route::get('/', [L::class, 'index'])->name('index');
    Route::get('gemini', [L::class, 'gemini'])->name('gemini');
    Route::put('gemini', [L::class, 'guardarGemini'])->name('gemini.guardar');
    Route::post('gemini/probar', [L::class, 'probarGemini'])->name('gemini.probar')->middleware('throttle:6,1');
    Route::get('nuevo', [L::class, 'create'])->name('crear');
    Route::post('/', [L::class, 'store'])->name('guardar');
    Route::get('{libro}', [L::class, 'show'])->name('ver');
    Route::get('{libro}/editar', [L::class, 'edit'])->name('editar');
    Route::put('{libro}', [L::class, 'update'])->name('actualizar');
    Route::delete('{libro}', [L::class, 'destroy'])->name('eliminar');
    Route::get('{libro}/estado', [L::class, 'estado'])->name('estado')->middleware('throttle:120,1');
    Route::post('{libro}/indice-ia', [L::class, 'indiceIa'])->name('indice-ia')->middleware('throttle:10,1');
    Route::post('{libro}/ficha-ia', [L::class, 'fichaIa'])->name('ficha-ia')->middleware('throttle:10,1');
    Route::post('{libro}/escribir-todo', [L::class, 'escribirTodo'])->name('escribir-todo')->middleware('throttle:10,1');
    Route::post('{libro}/pegar', [L::class, 'pegar'])->name('pegar');
    Route::post('{libro}/titulo/corregir', [L::class, 'corregirTitulo'])->name('titulo.corregir');
    Route::post('{libro}/titulo/bien', [L::class, 'tituloBien'])->name('titulo.bien');
    Route::post('{libro}/armar', [L::class, 'armar'])->name('armar')->middleware('throttle:10,1');
    Route::get('{libro}/descargar/{archivo}', [L::class, 'descargar'])->name('descargar')->whereIn('archivo', ['interior', 'portada', 'portada_jpg', 'epub', 'lectura']);
    Route::get('{libro}/vista-portada', [L::class, 'vistaPortada'])->name('vista-portada')->middleware('throttle:30,1');

    Route::post('{libro}/capitulos', [C::class, 'store'])->name('capitulos.guardar');
    Route::put('{libro}/capitulos/{capitulo}', [C::class, 'update'])->name('capitulos.actualizar');
    Route::delete('{libro}/capitulos/{capitulo}', [C::class, 'destroy'])->name('capitulos.eliminar');
    Route::post('{libro}/capitulos/{capitulo}/mover', [C::class, 'mover'])->name('capitulos.mover');
    Route::post('{libro}/capitulos/{capitulo}/ia', [C::class, 'ia'])->name('capitulos.ia')->middleware('throttle:20,1');
});
