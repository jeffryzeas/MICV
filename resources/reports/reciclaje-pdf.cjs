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
  // Diseño «pro» (como el Despacho): franja de colores arriba y pie de tres partes con número de página en cada hoja.
  const esc=t=>String(t||'').replace(/[<>&]/g,'');
  const pro=d.pro||null;
  if(pro){
   // Colores: [principal, acento, final]; por defecto el verde/azul de reciclaje. Solo #RRGGBB.
   const col=(Array.isArray(pro.colores)?pro.colores:[]).map(c=>/^#[0-9a-fA-F]{6}$/.test(String(c))?c:null);
   const [c1,c2,c3]=[col[0]||'#1B6B34',col[1]||'#5FA83A',col[2]||'#1D5FA8'];
   const barra='<div style="position:absolute;top:0;left:0;right:0;height:6px;display:flex;-webkit-print-color-adjust:exact"><span style="flex:0 0 57%;background:'+c1+'"></span><span style="flex:0 0 5%;background:'+c2+'"></span><span style="flex:1;background:'+c3+'"></span></div>';
   const pieP='<div style="width:100%;margin:0 12mm;border-top:1px solid #DDE3EA;padding-top:5px;display:flex;justify-content:space-between;font:8px Arial,sans-serif;color:#6B7785;-webkit-print-color-adjust:exact"><span>'+esc(pro.izq)+'</span><span style="color:'+c1+';font-weight:600;letter-spacing:1px">'+esc(pro.centro||'RECOLECTAMOS · RECICLAMOS · REUTILIZAMOS')+'</span><span>'+(pro.der?esc(pro.der)+' · ':'')+'Página <span class="pageNumber"></span> de <span class="totalPages"></span></span></div><div style="position:absolute;bottom:0;left:0;right:0;height:4px;display:flex;-webkit-print-color-adjust:exact"><span style="flex:0 0 62%;background:'+c1+'"></span><span style="flex:1;background:'+c3+'"></span></div>';
   const pdf=await page.pdf({printBackground:true,timeout:d.timeout||60000,format:d.formato==='a4'?'A4':'Letter',landscape:d.orientacion==='landscape',
    displayHeaderFooter:true,headerTemplate:barra,footerTemplate:pieP,margin:d.margen||{top:'12mm',right:'12mm',bottom:'16mm',left:'12mm'}});
   process.stdout.write(Buffer.from(pdf));return;
  }
  const conPie=d.pie!==null&&d.pie!==undefined;const pie=conPie?'<div style="width:100%;font:8px Arial,sans-serif;color:#64748b;padding:0 10mm;text-align:right">'+(d.pie?String(d.pie).replace(/[<>&]/g,'')+' · ':'')+'Página <span class="pageNumber"></span> de <span class="totalPages"></span></div>':'<span></span>';
  const pdf=await page.pdf({printBackground:true,timeout:d.timeout||60000,...(d.formato==='medida'?{width:d.ancho_mm+'mm',height:d.alto_mm+'mm'}:{format:d.formato==='a4'?'A4':'Letter'}),landscape:d.orientacion==='landscape',preferCSSPageSize:!!d.css_page,
   displayHeaderFooter:conPie,headerTemplate:'<span></span>',footerTemplate:pie,margin:d.margen||{top:0,right:0,bottom:0,left:0}});
  process.stdout.write(Buffer.from(pdf));
 }finally{await browser.close();}
})().catch(e=>{process.stderr.write(e.message);process.exitCode=1;});
