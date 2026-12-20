'use strict';
// PDF de los documentos de reciclaje con Chromium (en lugar de capturas de pantalla o mPDF).
const puppeteer=require('puppeteer');
(async()=>{
 let entrada='';for await(const parte of process.stdin){entrada+=parte;if(Buffer.byteLength(entrada)>24*1024*1024)throw Error('El documento excede el tamaño permitido.');}
 const d=JSON.parse(entrada);
 if(!['letter','a4','medida'].includes(d.formato)||!['portrait','landscape'].includes(d.orientacion))throw Error('Formato de documento inválido.');
 const browser=await puppeteer.launch({executablePath:d.chrome||undefined,headless:true,args:['--disable-dev-shm-usage','--font-render-hinting=none',...(d.no_sandbox?['--no-sandbox']:[])]});
 try{
  const page=await browser.newPage();page.setDefaultTimeout(d.timeout||60000);await page.setJavaScriptEnabled(false);
  // Solo imágenes incrustadas: no se consulta nada de afuera.
  await page.setRequestInterception(true);page.on('request',r=>/^(data:|about:)/.test(r.url())?r.continue():r.abort());
  await page.emulateMediaType('print');await page.setContent(d.html,{waitUntil:'load',timeout:d.timeout||60000});await page.evaluate(()=>document.fonts.ready);
  const conPie=d.pie!==null&&d.pie!==undefined;const pie=conPie?'<div style="width:100%;font:8px Arial,sans-serif;color:#64748b;padding:0 10mm;text-align:right">'+(d.pie?String(d.pie).replace(/[<>&]/g,'')+' · ':'')+'Página <span class="pageNumber"></span> de <span class="totalPages"></span></div>':'<span></span>';
  const pdf=await page.pdf({printBackground:true,timeout:d.timeout||60000,...(d.formato==='medida'?{width:d.ancho_mm+'mm',height:d.alto_mm+'mm'}:{format:d.formato==='a4'?'A4':'Letter'}),landscape:d.orientacion==='landscape',preferCSSPageSize:!!d.css_page,
   displayHeaderFooter:conPie,headerTemplate:'<span></span>',footerTemplate:pie,margin:d.margen||{top:0,right:0,bottom:0,left:0}});
  process.stdout.write(Buffer.from(pdf));
 }finally{await browser.close();}
})().catch(e=>{process.stderr.write(e.message);process.exitCode=1;});
