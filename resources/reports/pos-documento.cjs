'use strict';
const puppeteer=require('puppeteer');
(async()=>{
 let entrada='';for await(const parte of process.stdin){entrada+=parte;if(Buffer.byteLength(entrada)>8*1024*1024)throw Error('El documento excede el tamaño permitido.');}
 const d=JSON.parse(entrada);if(!['a4','voucher'].includes(d.formato)||![58,80].includes(d.ancho))throw Error('Formato de documento inválido.');
 const browser=await puppeteer.launch({executablePath:d.chrome||undefined,headless:true,args:['--disable-dev-shm-usage',...(d.no_sandbox?['--no-sandbox']:[])]});
 try{
  const page=await browser.newPage();page.setDefaultTimeout(d.timeout||60000);await page.setJavaScriptEnabled(false);
  // Los documentos contienen imágenes incrustadas. No se consultan URLs remotas.
  await page.setRequestInterception(true);page.on('request',r=>/^(data:|about:)/.test(r.url())?r.continue():r.abort());
  await page.setViewport({width:d.formato==='voucher'?Math.ceil(d.ancho*96/25.4):1123,height:1000,deviceScaleFactor:1});
  await page.emulateMediaType('print');await page.setContent(d.html,{waitUntil:'load',timeout:d.timeout||60000});await page.evaluate(()=>document.fonts.ready);
  let opciones={printBackground:true,timeout:d.timeout||60000};
  if(d.formato==='voucher'){
   const px=await page.$eval('.tiq',e=>Math.max(e.scrollHeight,e.getBoundingClientRect().height));const mm=Math.ceil(px*25.4/96+2);
   if(mm>3200)throw Error('El voucher es demasiado largo para PDF. Utilice el formato A4.');
   opciones={...opciones,width:d.ancho+'mm',height:Math.max(40,mm)+'mm',margin:{top:0,bottom:0,left:0,right:0},preferCSSPageSize:false};
  }else{
   opciones={...opciones,format:'A4',landscape:d.orientacion==='landscape',preferCSSPageSize:true,displayHeaderFooter:true,headerTemplate:'<span></span>',footerTemplate:'<div style="width:100%;font:9px Arial;color:#64748b;padding:0 14mm;text-align:right">Página <span class="pageNumber"></span> de <span class="totalPages"></span></div>'};
  }
  const pdf=await page.pdf(opciones);process.stdout.write(Buffer.from(pdf));
 }finally{await browser.close();}
})().catch(e=>{process.stderr.write(e.message);process.exitCode=1;});
