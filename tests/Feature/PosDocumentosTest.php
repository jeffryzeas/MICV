<?php
namespace Tests\Feature;

use App\Models\{Cyber,User};
use App\Models\Pos\{PosCaja,PosConfig,PosProducto,PosVenta};
use App\Services\Pos\{Comprobantes,DocumentoPdf,Ventas};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosDocumentosTest extends TestCase
{
    use RefreshDatabase;

    private function contexto():array
    {
        $cy=Cyber::create(['codigo'=>'DOC','nombre'=>'Comercial Prueba']);
        $u=User::create(['usuario'=>'DOC','name'=>'Cajero Prueba','email'=>'documentos@example.test','password'=>'clave-segura','rol'=>'admin','cyber_id'=>$cy->id,'activo'=>true]);
        $cfg=PosConfig::para($cy);$cfg->update(['impuesto_tasa'=>15,'usa_impuesto'=>true,'precios_con_impuesto'=>true,'ancho_tiquete'=>80,'nombre_comercial'=>'Comercial Prueba','metodos'=>[['clave'=>'efectivo','nombre'=>'Efectivo','activo'=>true],['clave'=>'tarjeta','nombre'=>'Tarjeta','activo'=>true]]]);
        $caja=PosCaja::create(['cyber_id'=>$cy->id,'user_id'=>$u->id,'abierta_en'=>now(),'monto_inicial'=>100]);
        $p=PosProducto::create(['cyber_id'=>$cy->id,'nombre'=>'Artículo <especial>','codigo'=>'ART-001','precio'=>115,'costo'=>40,'stock'=>20,'stock_minimo'=>20,'controla_stock'=>true,'activo'=>true]);
        $d=['clave_operacion'=>'11111111-1111-4111-8111-111111111111','cliente_nombre'=>'Cliente de prueba','items'=>[['producto_id'=>$p->id,'cantidad'=>1,'precio'=>115]],'pagos'=>[['metodo'=>'efectivo','monto'=>100],['metodo'=>'tarjeta','monto'=>25,'referencia'=>'REF-PRUEBA']]];
        $v=Ventas::registrar($d,$cfg,$caja,$u);$this->actingAs($u)->withSession(['pos_cyber'=>$cy->id]);
        return [$cfg,$caja,$u,$p,$v,$d];
    }
    private function capturarPdf():object
    {
        $pdf=new class extends DocumentoPdf {
            public array $llamadas=[];
            public function generar(string $html,string $formato='a4',int $ancho=80,string $orientacion='portrait'):string
            {$this->llamadas[]=compact('html','formato','ancho','orientacion');return "%PDF-1.7\nprueba";}
        };
        $this->app->instance(DocumentoPdf::class,$pdf);return $pdf;
    }
    public function test_venta_rapida_conserva_voucher_como_impresion_principal():void
    {
        [,,,,$v,$d]=$this->contexto();
        $r=$this->postJson(route('pos.ventas.guardar'),$d)->assertOk();
        $this->assertSame(route('pos.ventas.tiquete',$v),$r->json('urls.tiquete'));
        $this->assertSame(route('pos.ventas.factura',$v),$r->json('urls.factura'));
        $this->get(route('pos.vender'))->assertOk()->assertSee('Imprimir voucher')->assertSee('btnFacturaA4',false)->assertSee('ultima.urls.tiquete',false);
        $this->assertDatabaseCount('pos_ventas',1);
    }
    public function test_voucher_usa_impuestos_historicos_y_cambia_ancho_sin_modificar_venta():void
    {
        [$cfg,$caja,,$p,$v]=$this->contexto();
        $cfg->update(['impuesto_tasa'=>20]);
        foreach([80,58] as $ancho){
            $cfg->update(['ancho_tiquete'=>$ancho]);
            $r=$this->get(route('pos.ventas.tiquete',$v))->assertOk()->assertSee('COMPROBANTE DE VENTA')->assertSee('Artículo &lt;especial&gt;',false)->assertSee(\App\Services\Pos\Comprobantes::referencia($v))->assertSee('viewBox=',false)->assertSee('size:'.$ancho.'mm',false)->assertSee('15%')->assertDontSee('20%')->assertSee('REF-PRUEBA');
            $r->assertHeader('Cache-Control','no-store, private');
        }
        $this->assertEquals(115,$v->fresh()->total);$this->assertEquals(15,$v->impuesto);$this->assertEquals(19,$p->fresh()->stock);
        $this->assertEquals(190,$caja->resumen()['esperado']);
        $this->assertDatabaseCount('pos_ventas',1);
    }
    public function test_pdf_es_descarga_voucher_por_defecto_y_a4_es_opcional():void
    {
        [$cfg,,,,$v]=$this->contexto();$pdf=$this->capturarPdf();$cfg->update(['ancho_tiquete'=>58]);
        $this->get(route('pos.ventas.pdf',$v))->assertOk()->assertHeader('Content-Type','application/pdf')->assertDownload('Voucher_'.\App\Services\Pos\Comprobantes::referencia($v).'.pdf');
        $this->assertSame('voucher',$pdf->llamadas[0]['formato']);$this->assertSame(58,$pdf->llamadas[0]['ancho']);
        $this->get(route('pos.ventas.factura',$v))->assertOk()->assertSee('Factura de venta')->assertSee('A4 portrait',false);
        $this->get(route('pos.ventas.pdf',[$v,'formato'=>'a4']))->assertOk()->assertDownload('Factura_A4_'.\App\Services\Pos\Comprobantes::referencia($v).'.pdf');
        $this->assertSame('a4',$pdf->llamadas[1]['formato']);
        $this->get(route('pos.ventas.pdf',[$v,'formato'=>'otro']))->assertSessionHasErrors('formato');
        $this->assertCount(2,$pdf->llamadas);
    }
    public function test_codigo_de_barras_encuentra_venta_de_otro_dia_y_respeta_negocio():void
    {
        [,,,,$v]=$this->contexto();$v->forceFill(['created_at'=>now()->subMonths(2)])->save();
        $this->get(route('pos.ventas',['q'=>Comprobantes::referencia($v)]))->assertRedirect(route('pos.ventas.show',$v));
        $otro=Cyber::create(['codigo'=>'OTRO','nombre'=>'Otro negocio']);
        $this->withSession(['pos_cyber'=>$otro->id]);
        $this->get(route('pos.ventas',['q'=>Comprobantes::referencia($v)]))->assertOk()->assertDontSee('Cliente de prueba');
        foreach(['tiquete','factura','pdf'] as $accion)$this->get(route('pos.ventas.'.$accion,$v))->assertNotFound();
    }
    public function test_reportes_historicos_concilian_pagos_y_excluyen_anuladas():void
    {
        [$cfg,$caja,$u,$p,$v,$d]=$this->contexto();
        $d['clave_operacion']='22222222-2222-4222-8222-222222222222';$anulada=Ventas::registrar($d,$cfg,$caja,$u);Ventas::anular($anulada,$u,'Prueba de anulación');
        $cfg->update(['impuesto_tasa'=>30]);$pdf=$this->capturarPdf();
        $r=$this->get(route('pos.reportes'))->assertOk();
        $this->assertEquals(60,$r->viewData('ganancia'));$this->assertEquals(60,$r->viewData('top')->first()->ganancia);
        $this->assertEquals(90,$r->viewData('porMetodo')['efectivo']);$this->assertEquals(25,$r->viewData('porMetodo')['tarjeta']);$this->assertSame(1,$r->viewData('anuladas'));
        $this->get(route('pos.reportes.pdf'))->assertOk()->assertDownload('Reporte_ventas.pdf');
        $this->assertStringContainsString('Detalle diario',$pdf->llamadas[0]['html']);$this->assertStringContainsString('A4',$pdf->llamadas[0]['html']);
        $this->get(route('pos.cajas.pdf',$caja))->assertOk()->assertDownload('Caja_'.$caja->id.'.pdf');
        $this->assertStringContainsString('Arqueo y movimientos',$pdf->llamadas[1]['html']);
        $this->get(route('pos.reportes.inventario.pdf'))->assertOk()->assertDownload('Inventario_POS.pdf');
        $this->assertStringContainsString('ART-001',$pdf->llamadas[2]['html']);$this->assertSame('landscape',$pdf->llamadas[2]['orientacion']);
        $this->assertEquals(19,$p->fresh()->stock);
    }
    public function test_pdf_de_caja_cerrada_conserva_el_arqueo_guardado():void
    {
        [,$caja,,,$v]=$this->contexto();$pdf=$this->capturarPdf();
        $caja->update(['estado'=>'cerrada','cerrada_en'=>now(),'efectivo_esperado'=>190,'efectivo_contado'=>195,'diferencia'=>5]);
        $v->update(['estado'=>'anulada']);
        $this->get(route('pos.cajas.pdf',$caja))->assertOk();
        $this->assertStringContainsString('Efectivo esperado al cierre',$pdf->llamadas[0]['html']);
        $this->assertStringContainsString('190.00',$pdf->llamadas[0]['html']);
    }
    public function test_reporte_no_trunca_dias_despues_del_dia_62():void
    {
        [$cfg,$caja,$u,,$v,$d]=$this->contexto();$v->forceFill(['created_at'=>now()->subDays(100)])->save();$d['clave_operacion']='22222222-2222-4222-8222-222222222222';Ventas::registrar($d,$cfg,$caja,$u);$pdf=$this->capturarPdf();
        $this->get(route('pos.reportes.pdf',['periodo'=>'rango','desde'=>now()->subDays(101)->toDateString(),'hasta'=>today()->toDateString()]))->assertOk();
        $this->assertStringContainsString(now()->subDays(100)->format('d/m/Y'),$pdf->llamadas[0]['html']);$this->assertStringContainsString('<td>'.today()->format('d/m/Y').'</td>',$pdf->llamadas[0]['html']);
    }
    public function test_permisos_y_aislamiento_se_aplican_a_las_nuevas_descargas():void
    {
        [$cfg,$caja,$u,,$v]=$this->contexto();$pdf=$this->capturarPdf();
        $this->withoutMiddleware([\App\Http\Middleware\CorreoVerificado::class,\App\Http\Middleware\AceptaTerminos::class]);
        $this->otroAdmin();$u->update(['rol'=>'cyber','permisos'=>['pos.ventas']]);$this->actingAs($u->refresh());
        $this->get(route('pos.ventas.pdf',$v))->assertOk();
        $this->get(route('pos.cajas.pdf',$caja))->assertForbidden();
        $this->get(route('pos.reportes.inventario.pdf'))->assertForbidden();
        $otro=Cyber::create(['codigo'=>'AJENO','nombre'=>'Reservado']);
        $ajena=PosVenta::create(['cyber_id'=>$otro->id,'caja_id'=>$caja->id,'user_id'=>$u->id,'consecutivo'=>1,'numero'=>'AJENA','total'=>1]);
        $this->get(route('pos.ventas.pdf',[$ajena,'cyber'=>$otro->id]))->assertNotFound();
        $this->assertCount(1,$pdf->llamadas);
    }

}
