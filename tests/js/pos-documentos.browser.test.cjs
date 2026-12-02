'use strict';
const {test,before,after}=require('node:test');
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const fs=require('node:fs');
const path=require('node:path');
const puppeteer=require('puppeteer');
let browser,documentos;
before(async()=>{
 documentos=JSON.parse(execFileSync(process.env.MICV_PHP_PATH||'php',['tests/browser/pos-documentos.php'],{cwd:path.resolve(__dirname,'../..'),maxBuffer:2*1024*1024,encoding:'utf8'}));
 browser=await puppeteer.launch({executablePath:process.env.MICV_CHROME_PATH||undefined,headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});
});
after(async()=>{await browser?.close();});
for(const ancho of[58,80])test(`Voucher ${ancho} mm: texto y barras dentro del área imprimible`,async()=>{
 const page=await browser.newPage();try{
  await page.setViewport({width:Math.ceil(ancho*96/25.4),height:1200});await page.emulateMediaType('print');await page.setContent(documentos['voucher'+ancho]);
  const medidas=await page.evaluate(()=>{
   const a=document.querySelector('.tiq').getBoundingClientRect(),s=document.querySelector('.codigo svg').getBoundingClientRect();
   return {width:a.width,scroll:document.documentElement.scrollWidth,viewport:innerWidth,left:s.left,right:s.right,barcodeWidth:s.width,viewBox:document.querySelector('svg').getAttribute('viewBox'),texto:document.body.innerText};
  });
  assert(medidas.width<(ancho*96/25.4));assert(medidas.scroll<=medidas.viewport);assert(medidas.left>=0&&medidas.right<=medidas.viewport);assert(medidas.barcodeWidth>100);assert(medidas.viewBox);
  assert.match(medidas.texto,/C\$207\.00/);assert.match(medidas.texto,/C\$27\.00/);assert.match(medidas.texto,/PV0000000001/);
  if(process.env.MICV_POS_QA_DIR)await page.screenshot({path:path.join(process.env.MICV_POS_QA_DIR,`voucher-${ancho}.png`),fullPage:true});
 }finally{await page.close();}
});
test('Facturas A4 sin recortes horizontales y detalle completo de venta larga',async()=>{
 const page=await browser.newPage();try{
  await page.setViewport({width:688,height:1000});await page.emulateMediaType('print');await page.setContent(documentos['a4-largo']);
  const datos=await page.evaluate(()=>({filas:document.querySelectorAll('.detalle tbody tr').length,scroll:document.documentElement.scrollWidth,viewport:innerWidth,texto:document.body.innerText}));
  assert.equal(datos.filas,85);assert(datos.scroll<=datos.viewport+1);assert.match(datos.texto,/LÍNEA 085/);
  if(process.env.MICV_POS_QA_DIR)await page.screenshot({path:path.join(process.env.MICV_POS_QA_DIR,'a4-largo.png'),fullPage:true});
 }finally{await page.close();}
});
for(const [nombre,formato,ancho,orientacion]of[['voucher80','voucher',80,'portrait'],['voucher58','voucher',58,'portrait'],['a4-largo','a4',80,'portrait'],['ventas','a4',80,'portrait'],['caja','a4',80,'portrait'],['inventario','a4',80,'landscape']])test(`Chromium produce PDF real: ${nombre}`,()=>{
 const bin=execFileSync(process.execPath,['resources/reports/pos-documento.cjs'],{cwd:path.resolve(__dirname,'../..'),input:JSON.stringify({html:documentos[nombre],formato,ancho,orientacion,chrome:process.env.MICV_CHROME_PATH,no_sandbox:true,timeout:30000}),maxBuffer:5*1024*1024});
 assert.equal(bin.subarray(0,5).toString(),'%PDF-');assert(bin.length>10000);
 if(process.env.MICV_POS_QA_DIR)fs.writeFileSync(path.join(process.env.MICV_POS_QA_DIR,nombre+'.pdf'),bin);
});
