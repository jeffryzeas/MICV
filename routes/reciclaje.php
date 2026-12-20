<?php

use App\Http\Controllers\Reciclaje\AuditoriaController;
use App\Http\Controllers\Reciclaje\BoletaController;
use App\Http\Controllers\Reciclaje\CargaController;
use App\Http\Controllers\Reciclaje\CertificadoController;
use App\Http\Controllers\Reciclaje\ClienteController;
use App\Http\Controllers\Reciclaje\DesechoController;
use App\Http\Controllers\Reciclaje\DespachoController;
use App\Http\Controllers\Reciclaje\EtiquetaController;
use App\Http\Controllers\Reciclaje\FirmaConfiguracionController;
use App\Http\Controllers\Reciclaje\InformeEstanonController;
use App\Http\Controllers\Reciclaje\InicioController;
use App\Http\Controllers\Reciclaje\InsumoController;
use App\Http\Controllers\Reciclaje\MensajeController;
use App\Http\Controllers\Reciclaje\OrdenTrabajoController;
use App\Http\Controllers\Reciclaje\PdfController;
use App\Http\Controllers\Reciclaje\PerfilNegocioController;
use App\Http\Controllers\Reciclaje\PersonalController;
use App\Http\Controllers\Reciclaje\PichingaController;
use App\Http\Controllers\Reciclaje\PinturaController;
use App\Http\Controllers\Reciclaje\ProveedorController;
use App\Http\Controllers\Reciclaje\ReporteController;
use App\Http\Controllers\Reciclaje\ResumenController;
use App\Http\Controllers\Reciclaje\SolventeController;
use App\Http\Controllers\Reciclaje\TransporteController;
use Illuminate\Support\Facades\Route;

// Módulos de reciclaje (antes el sistema REI). Cada recicladora es un negocio:
// el administrador le activa los módulos y el encargado da permiso a su personal.
Route::prefix('reciclaje')->name('reciclaje.')->middleware('rol:admin,cyber')->group(function () {
    Route::get('/', [InicioController::class, 'index'])->name('inicio')->middleware('reciclaje');
    Route::get('negocio/{cyber}', [InicioController::class, 'negocio'])->name('negocio')->middleware('rol:admin');

    // Modulos operativos (protegidos por permiso)
    Route::get('boletas-reporte', [BoletaController::class, 'reporte'])->name('boletas.reporte')->middleware('reciclaje:rec_boletas');
    Route::get('boletas-reporte/excel', [BoletaController::class, 'excel'])->name('boletas.excel')->middleware('reciclaje:rec_boletas');
    Route::get('boletas-reporte/pdf', [BoletaController::class, 'reportePdf'])->name('boletas.reportePdf')->middleware('reciclaje:rec_boletas');
    Route::get('boletas/{boleta}/pdf', [BoletaController::class, 'pdf'])->name('boletas.pdf')->middleware('reciclaje:rec_boletas');
    Route::resource('boletas', BoletaController::class)->middleware('reciclaje:rec_boletas');

    // Informe mensual de estañones · solo recolecciones de proveedores
    Route::get('informes-estanones', [InformeEstanonController::class, 'index'])->name('informes-estanones.index')->middleware('reciclaje:rec_informes_estanones');
    Route::post('informes-estanones', [InformeEstanonController::class, 'store'])->name('informes-estanones.store')->middleware('reciclaje:rec_informes_estanones');
    Route::get('informes-estanones/{informe}', [InformeEstanonController::class, 'show'])->name('informes-estanones.show')->middleware('reciclaje:rec_informes_estanones');
    Route::post('informes-estanones/{informe}/sincronizar', [InformeEstanonController::class, 'sincronizar'])->name('informes-estanones.sincronizar')->middleware('reciclaje:rec_informes_estanones');
    Route::put('informes-estanones/{informe}/firmas', [InformeEstanonController::class, 'updateFirmas'])->name('informes-estanones.firmas')->middleware('reciclaje:rec_informes_estanones');
    Route::put('informes-estanones/{informe}/comentarios', [InformeEstanonController::class, 'updateComentariosIndividuales'])->name('informes-estanones.comentarios')->middleware('reciclaje:rec_informes_estanones');
    Route::post('informes-estanones/{informe}/comentario-masivo', [InformeEstanonController::class, 'aplicarComentario'])->name('informes-estanones.comentario-masivo')->middleware('reciclaje:rec_informes_estanones');
    Route::get('informes-estanones/{informe}/pdf', [InformeEstanonController::class, 'pdf'])->name('informes-estanones.pdf')->middleware('reciclaje:rec_informes_estanones');
    // Documentos que SOLO nacen del Despacho (no se crean manualmente).
    Route::post('ordenes/{orden}/finalizar', [OrdenTrabajoController::class, 'finalizar'])->name('ordenes.finalizar')->middleware('reciclaje:rec_ordenes');
    Route::resource('ordenes', OrdenTrabajoController::class)->parameters(['ordenes' => 'orden'])->except(['create', 'store'])->middleware('reciclaje:rec_ordenes');
    Route::get('despachos-exportar', [DespachoController::class, 'exportar'])->name('despachos.exportar')->middleware('reciclaje:rec_despachos');
    Route::resource('despachos', DespachoController::class)->middleware('reciclaje:rec_despachos');
    Route::get('despachos/{despacho}/llenar', [DespachoController::class, 'llenar'])->name('despachos.llenar')->middleware('reciclaje:rec_despachos');
    // El Certificado se llena solo (desde el Despacho): aquí solo se ve/imprime.
    Route::resource('certificados', CertificadoController::class)->only(['index', 'show', 'edit', 'update', 'destroy'])->middleware('reciclaje:rec_certificados');
    Route::resource('etiquetas', EtiquetaController::class)->except(['create', 'store'])->middleware('reciclaje:rec_etiquetas');

    // Cargas por viaje / trailer · productos y bloques exclusivos de cada viaje
    Route::get('cargas', [CargaController::class, 'index'])->name('cargas.index')->middleware('reciclaje:rec_cargas');
    Route::post('cargas', [CargaController::class, 'store'])->name('cargas.store')->middleware('reciclaje:rec_cargas');
    Route::get('cargas/{carga}', [CargaController::class, 'show'])->name('cargas.show')->middleware('reciclaje:rec_cargas');
    Route::put('cargas/{carga}', [CargaController::class, 'update'])->name('cargas.update')->middleware('reciclaje:rec_cargas');
    Route::delete('cargas/{carga}', [CargaController::class, 'destroy'])->name('cargas.destroy')->middleware('reciclaje:rec_cargas');
    Route::post('cargas/{carga}/productos', [CargaController::class, 'agregarProducto'])->name('cargas.productos.store')->middleware('reciclaje:rec_cargas');
    Route::put('cargas/{carga}/productos/{producto}', [CargaController::class, 'actualizarProducto'])->name('cargas.productos.update')->middleware('reciclaje:rec_cargas');
    Route::delete('cargas/{carga}/productos/{producto}', [CargaController::class, 'borrarProducto'])->name('cargas.productos.destroy')->middleware('reciclaje:rec_cargas');
    Route::post('cargas/{carga}/bloques', [CargaController::class, 'agregarBloque'])->name('cargas.bloques.store')->middleware('reciclaje:rec_cargas');
    Route::put('cargas/{carga}/bloques/{bloque}', [CargaController::class, 'actualizarBloque'])->name('cargas.bloques.update')->middleware('reciclaje:rec_cargas');
    Route::delete('cargas/{carga}/bloques/{bloque}', [CargaController::class, 'borrarBloque'])->name('cargas.bloques.destroy')->middleware('reciclaje:rec_cargas');
    Route::post('cargas/{carga}/bloques/{bloque}/items', [CargaController::class, 'agregarItem'])->name('cargas.items.store')->middleware('reciclaje:rec_cargas');
    Route::put('cargas/{carga}/bloques/{bloque}/items/{item}', [CargaController::class, 'actualizarItem'])->name('cargas.items.update')->middleware('reciclaje:rec_cargas');
    Route::delete('cargas/{carga}/bloques/{bloque}/items/{item}', [CargaController::class, 'borrarItem'])->name('cargas.items.destroy')->middleware('reciclaje:rec_cargas');
    Route::post('cargas/{carga}/finalizar', [CargaController::class, 'finalizar'])->name('cargas.finalizar')->middleware('reciclaje:rec_cargas');
    Route::post('cargas/{carga}/restaurar', [CargaController::class, 'restaurar'])->name('cargas.restaurar')->middleware('reciclaje:rec_cargas');
    Route::get('cargas/{carga}/pdf', [CargaController::class, 'pdf'])->name('cargas.pdf')->middleware('reciclaje:rec_cargas');

    // Catalogos
    Route::resource('clientes', ClienteController::class)->middleware('reciclaje:rec_clientes');
    Route::resource('proveedores', ProveedorController::class)->parameters(['proveedores' => 'proveedor'])->middleware('reciclaje:rec_proveedores');
    Route::resource('personal', PersonalController::class)->parameters(['personal' => 'persona'])->middleware('reciclaje:rec_personal');
    Route::get('configuracion-firmas', [FirmaConfiguracionController::class, 'index'])->name('firmas.index')->middleware('reciclaje:rec_firmas');
    Route::put('configuracion-firmas', [FirmaConfiguracionController::class, 'update'])->name('firmas.update')->middleware('reciclaje:rec_firmas');
    Route::resource('transportes', TransporteController::class)->except(['show'])->middleware('reciclaje:rec_transporte');

    // Inventario · Solventes
    Route::resource('solventes', SolventeController::class)->middleware('reciclaje:rec_solventes');
    Route::post('solventes/{solvente}/consumo', [SolventeController::class, 'consumo'])->name('solventes.consumo')->middleware('reciclaje:rec_solventes');
    Route::put('solventes/{solvente}/consumo/{consumo}', [SolventeController::class, 'actualizarConsumo'])->name('solventes.consumo.actualizar')->middleware('reciclaje:rec_solventes');
    Route::delete('solventes/{solvente}/consumo/{consumo}', [SolventeController::class, 'borrarConsumo'])->name('solventes.consumo.borrar')->middleware('reciclaje:rec_solventes');
    Route::post('solventes/{solvente}/finalizar', [SolventeController::class, 'finalizar'])->name('solventes.finalizar')->middleware('reciclaje:rec_solventes');
    Route::get('solventes/{solvente}/pdf', [SolventeController::class, 'pdf'])->name('solventes.pdf')->middleware('reciclaje:rec_solventes');

    // Inventario · Pintura
    Route::resource('pinturas', PinturaController::class)->middleware('reciclaje:rec_pinturas');
    Route::post('pinturas/{pintura}/entrada', [PinturaController::class, 'agregarEntrada'])->name('pinturas.entrada')->middleware('reciclaje:rec_pinturas');
    Route::post('pinturas/{pintura}/gasto', [PinturaController::class, 'gasto'])->name('pinturas.gasto')->middleware('reciclaje:rec_pinturas');
    Route::get('pinturas/{pintura}/pdf', [PinturaController::class, 'pdf'])->name('pinturas.pdf')->middleware('reciclaje:rec_pinturas');
    Route::delete('pinturas/{pintura}/gasto/{gasto}', [PinturaController::class, 'borrarGasto'])->name('pinturas.gasto.borrar')->middleware('reciclaje:rec_pinturas');
    Route::put('pinturas/{pintura}/gasto/{gasto}', [PinturaController::class, 'actualizarGasto'])->name('pinturas.gasto.actualizar')->middleware('reciclaje:rec_pinturas');
    Route::put('pinturas/{pintura}/entrada/{entrada}', [PinturaController::class, 'actualizarEntrada'])->name('pinturas.entrada.actualizar')->middleware('reciclaje:rec_pinturas');
    Route::delete('pinturas/{pintura}/entrada/{entrada}', [PinturaController::class, 'borrarEntrada'])->name('pinturas.entrada.borrar')->middleware('reciclaje:rec_pinturas');

    // Inventario · Insumos (trapos, fibra, alambrina, esponja, otros)
    Route::resource('insumos', InsumoController::class)->middleware('reciclaje:rec_insumos');
    Route::post('insumos/{insumo}/movimiento', [InsumoController::class, 'movimiento'])->name('insumos.movimiento')->middleware('reciclaje:rec_insumos');
    Route::delete('insumos/{insumo}/movimiento/{movimiento}', [InsumoController::class, 'borrarMovimiento'])->name('insumos.movimiento.borrar')->middleware('reciclaje:rec_insumos');
    Route::get('insumos/{insumo}/pdf', [InsumoController::class, 'pdf'])->name('insumos.pdf')->middleware('reciclaje:rec_insumos');

    // Desechos de envases
    Route::get('desechos/informe/pdf', [DesechoController::class, 'pdf'])->name('desechos.pdf')->middleware('reciclaje:rec_desechos');
    Route::resource('desechos', DesechoController::class)->except(['show'])->middleware('reciclaje:rec_desechos');

    // Lavado de pichingas
    Route::get('pichingas', [PichingaController::class, 'index'])->name('pichingas.index')->middleware('reciclaje:rec_pichingas');
    Route::get('pichingas-historial', [PichingaController::class, 'historial'])->name('pichingas.historial')->middleware('reciclaje:rec_pichingas');
    Route::get('pichingas-historial/pdf', [PichingaController::class, 'pdf'])->name('pichingas.pdf')->middleware('reciclaje:rec_pichingas');
    Route::post('pichingas', [PichingaController::class, 'store'])->name('pichingas.store')->middleware('reciclaje:rec_pichingas');
    Route::post('pichingas-tipo', [PichingaController::class, 'agregarTipo'])->name('pichingas.tipo')->middleware('reciclaje:rec_pichingas');
    Route::put('pichingas-tipo/{tipo}', [PichingaController::class, 'actualizarTipo'])->name('pichingas.tipo.actualizar')->middleware('reciclaje:rec_pichingas');
    Route::patch('pichingas-tipo/{tipo}/estado', [PichingaController::class, 'estadoTipo'])->name('pichingas.tipo.estado')->middleware('reciclaje:rec_pichingas');
    Route::delete('pichingas-tipo/{tipo}', [PichingaController::class, 'borrarTipo'])->name('pichingas.tipo.borrar')->middleware('reciclaje:rec_pichingas');
    Route::put('pichingas/{pichinga}', [PichingaController::class, 'update'])->name('pichingas.update')->middleware('reciclaje:rec_pichingas');
    Route::delete('pichingas/{pichinga}', [PichingaController::class, 'destroy'])->name('pichingas.destroy')->middleware('reciclaje:rec_pichingas');

    // Mensajes / SMS (central)
    Route::get('mensajes', [MensajeController::class, 'index'])->name('mensajes.index')->middleware('reciclaje:rec_mensajes');

    // Reportes (solo vista en pantalla)
    Route::get('reportes', [ReporteController::class, 'index'])->name('reportes.index')->middleware('reciclaje:rec_reportes');
    Route::get('reportes/pdf', [ReporteController::class, 'pdf'])->name('reportes.pdf')->middleware('reciclaje:rec_reportes');

    // Resumen del día (SMS maestro)
    Route::get('resumen-dia', [ResumenController::class, 'index'])->name('resumen.dia')->middleware('reciclaje:rec_resumen');

    // Calculadora
    Route::get('calculadora', fn () => view('reciclaje.herramientas.calculadora'))->name('calculadora')->middleware('reciclaje:rec_calculadora');

    // Auditoria (solo lectura)
    Route::get('auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index')->middleware('reciclaje:rec_auditoria');

    Route::get('perfil-negocio', [PerfilNegocioController::class, 'edit'])->name('perfil.edit')->middleware('reciclaje:rec_perfil');
    Route::put('perfil-negocio', [PerfilNegocioController::class, 'update'])->name('perfil.update')->middleware('reciclaje:rec_perfil');


    // Reporte diario al jefe por WhatsApp (con PDF) y cumpleaños
    Route::get('reporte-diario', [\App\Http\Controllers\Reciclaje\AvisoController::class, 'index'])->name('avisos.index')->middleware('reciclaje:rec_avisos');
    Route::put('reporte-diario', [\App\Http\Controllers\Reciclaje\AvisoController::class, 'guardar'])->name('avisos.guardar')->middleware('reciclaje:rec_avisos');
    Route::post('reporte-diario/enviar', [\App\Http\Controllers\Reciclaje\AvisoController::class, 'enviar'])->name('avisos.enviar')->middleware(['reciclaje:rec_avisos', 'throttle:10,1']);
    Route::get('reporte-diario/pdf', [\App\Http\Controllers\Reciclaje\AvisoController::class, 'pdf'])->name('avisos.pdf')->middleware('reciclaje:rec_avisos');
    Route::post('reporte-diario/plantillas', [\App\Http\Controllers\Reciclaje\AvisoController::class, 'plantillas'])->name('avisos.plantillas')->middleware(['reciclaje', 'rol:admin']);
    Route::get('cumpleanos', [\App\Http\Controllers\Reciclaje\CumpleanosController::class, 'index'])->name('cumpleanos.index')->middleware('reciclaje:rec_cumpleanos');
    Route::put('cumpleanos', [\App\Http\Controllers\Reciclaje\CumpleanosController::class, 'guardar'])->name('cumpleanos.guardar')->middleware('reciclaje:rec_cumpleanos');
    Route::post('cumpleanos/felicitar', [\App\Http\Controllers\Reciclaje\CumpleanosController::class, 'felicitar'])->name('cumpleanos.felicitar')->middleware(['reciclaje:rec_cumpleanos', 'throttle:20,1']);

    // PDF de los documentos (Chromium, en el servidor)
    Route::get('pdf/orden/{orden}', [PdfController::class, 'orden'])->name('pdf.orden')->middleware('reciclaje:rec_ordenes');
    Route::get('pdf/despacho/{despacho}', [PdfController::class, 'despacho'])->name('pdf.despacho')->middleware('reciclaje:rec_despachos');
    Route::get('pdf/certificado/{certificado}', [PdfController::class, 'certificado'])->name('pdf.certificado')->middleware('reciclaje:rec_certificados');
    Route::get('pdf/etiqueta/{etiqueta}', [PdfController::class, 'etiqueta'])->name('pdf.etiqueta')->middleware('reciclaje:rec_etiquetas');

});
