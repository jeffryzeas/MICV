<?php

use App\Http\Controllers\NasaController as C;
use App\Http\Middleware\AccesoNasa;
use Illuminate\Support\Facades\Route;

// Módulo NASA (admin siempre; negocios y clientes si el admin lo habilita).
Route::prefix('nasa')->name('nasa.')->middleware(AccesoNasa::class)->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('foto-del-dia', [C::class, 'apod'])->name('apod');
    Route::get('asteroides', [C::class, 'asteroides'])->name('asteroides');
    Route::get('tierra', [C::class, 'tierra'])->name('tierra');
    Route::get('clima-espacial', [C::class, 'clima'])->name('clima');
    Route::get('biblioteca', [C::class, 'biblioteca'])->name('biblioteca');
    Route::get('exoplanetas', [C::class, 'exoplanetas'])->name('exoplanetas');
    Route::get('favoritos', [C::class, 'favoritos'])->name('favoritos');

    Route::middleware('throttle:180,1,micv-nasa-')->prefix('api')->name('api.')->group(function () {
        Route::get('inicio/{que}', [C::class, 'apiInicio'])->name('inicio');
        Route::get('apod', [C::class, 'apiApod'])->name('apod');
        Route::get('asteroides/{que}', [C::class, 'apiAsteroides'])->name('asteroides');
        Route::get('tierra/{que}', [C::class, 'apiTierra'])->name('tierra');
        Route::get('clima/{que}', [C::class, 'apiClima'])->name('clima');
        Route::get('biblioteca/{que}', [C::class, 'apiBiblioteca'])->name('biblioteca');
        Route::get('exoplanetas/{que}', [C::class, 'apiExoplanetas'])->name('exoplanetas');
        Route::get('favoritos', [C::class, 'misFavoritos'])->name('favoritos');
        Route::post('favoritos', [C::class, 'favorito'])->name('favorito');
    });

    Route::middleware('rol:admin')->group(function () {
        Route::get('configuracion', [C::class, 'configuracion'])->name('configuracion');
        Route::post('configuracion', [C::class, 'guardarConfiguracion'])->name('configuracion.guardar');
        Route::post('configuracion/probar', [C::class, 'probar'])->name('configuracion.probar')->middleware('throttle:10,1');
        Route::post('configuracion/vaciar', [C::class, 'vaciar'])->name('configuracion.vaciar');
    });
});
