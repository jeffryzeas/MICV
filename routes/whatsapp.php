<?php

use App\Http\Controllers\WhatsApp\BandejaController as B;
use App\Http\Controllers\WhatsApp\ConexionController as C;
use App\Http\Controllers\WhatsApp\CrmController as K;
use App\Http\Controllers\WhatsApp\PlantillaController as P;
use Illuminate\Support\Facades\Route;

// WhatsApp del negocio (API oficial de Meta). Solo el administrador.
Route::prefix('whatsapp')->name('whatsapp.')->middleware('rol:admin')->group(function () {
    Route::get('/', [B::class, 'index'])->name('index');
    Route::get('programados', [B::class, 'programados'])->name('programados');

    Route::middleware('throttle:240,1,micv-wa-')->prefix('api')->name('api.')->group(function () {
        Route::get('contactos', [B::class, 'contactos'])->name('contactos');
        Route::post('contactos', [B::class, 'nuevo'])->name('nuevo');
        Route::get('contactos/{contacto}', [B::class, 'conversacion'])->name('conversacion');
        Route::post('contactos/{contacto}/enviar', [B::class, 'enviar'])->name('enviar')->middleware('throttle:40,1,micv-wa-enviar-');
        Route::post('contactos/{contacto}/no-contactar', [B::class, 'noContactar'])->name('no-contactar');
        Route::patch('contactos/{contacto}', [K::class, 'actualizar'])->name('contacto');
        Route::post('entregas/{entrega}/reintentar', [K::class, 'reintentar'])->name('entregas.reintentar');
        Route::get('respuestas', [K::class, 'respuestas'])->name('respuestas');
        Route::post('respuestas', [K::class, 'guardarRespuesta'])->name('respuestas.guardar');
        Route::delete('respuestas/{respuesta}', [K::class, 'borrarRespuesta'])->name('respuestas.borrar');
    });
    Route::get('mensajes/{mensaje}/archivo', [B::class, 'archivo'])->name('mensajes.archivo');
    Route::post('mensajes/{mensaje}/reaccion', [B::class, 'reaccionar'])->name('mensajes.reaccion')->middleware('throttle:60,1,micv-wa-reac-');
    Route::post('mensajes/{mensaje}/cancelar', [B::class, 'cancelar'])->name('mensajes.cancelar');
    Route::post('mensajes/{mensaje}/reintentar', [B::class, 'reintentar'])->name('mensajes.reintentar');

    // CV o tarjeta del cliente por WhatsApp (directo o con «¿Desea recibirlo?»)
    Route::post('clientes/{cliente}/enviar/{tipo}', [K::class, 'ofrecer'])->whereIn('tipo', ['cv', 'tarjeta'])->name('ofrecer')->middleware('throttle:20,1,micv-wa-ofrecer-');

    Route::get('plantillas', [P::class, 'index'])->name('plantillas');
    Route::post('plantillas/sistema/{cual}', [P::class, 'sistema'])->whereIn('cual', ['codigo', 'aviso', 'rec_resumen', 'cumple', 'saludo'])->name('plantillas.sistema');
    Route::post('plantillas/sugeridas/{clave}', [P::class, 'sugerida'])->name('plantillas.sugerida')->middleware('throttle:10,1,micv-wa-sug-');
    Route::post('plantillas', [P::class, 'store'])->name('plantillas.store');
    Route::post('plantillas/sincronizar', [P::class, 'sincronizar'])->name('plantillas.sincronizar');
    Route::post('plantillas/{plantilla}/variables', [P::class, 'variables'])->name('plantillas.variables');
    Route::post('plantillas/{plantilla}/enviar', [P::class, 'enviar'])->name('plantillas.enviar')->middleware('throttle:20,1,micv-wa-pl-');
    Route::get('api/clientes', [P::class, 'clientes'])->name('api.clientes')->middleware('throttle:240,1,micv-wa-');
    Route::delete('plantillas/{plantilla}', [P::class, 'destroy'])->name('plantillas.destroy');

    Route::get('conexion', [C::class, 'index'])->name('conexion');
    Route::post('conexion/app', [C::class, 'guardarApp'])->name('conexion.app');
    Route::post('conexion/completar', [C::class, 'completar'])->name('conexion.completar');
    Route::post('conexion/manual', [C::class, 'manual'])->name('conexion.manual');
    Route::post('conexion/refrescar', [C::class, 'refrescar'])->name('conexion.refrescar');
    Route::post('conexion/webhook', [C::class, 'webhook'])->name('conexion.webhook');
    Route::post('conexion/sincronizar', [C::class, 'sincronizar'])->name('conexion.sincronizar');
    Route::post('conexion/probar', [C::class, 'probar'])->name('conexion.probar')->middleware('throttle:10,1');
    Route::post('conexion/limite', [C::class, 'limite'])->name('conexion.limite');
    Route::post('conexion/desconectar', [C::class, 'desconectar'])->name('conexion.desconectar');
});
