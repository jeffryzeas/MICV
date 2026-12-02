'use strict';
const {test,before,after}=require('node:test');
const assert=require('node:assert/strict');
const path=require('node:path');
const fs=require('node:fs/promises');
const {execFileSync}=require('node:child_process');
const puppeteer=require('puppeteer');
const root=path.resolve(__dirname,'../..');let browser,normal,restaurado;
before(async()=>{
 normal=execFileSync(process.env.MICV_PHP_PATH||'php',[path.join(root,'tests/browser/solicitud-documento.php')],{cwd:root,encoding:'utf8',maxBuffer:8*1024*1024});
 assert.ok(normal.includes('id="scv-form"'),'La vista debe renderizar el formulario.');
 restaurado=execFileSync(process.env.MICV_PHP_PATH||'php',[path.join(root,'tests/browser/solicitud-documento.php'),'pasaporte'],{cwd:root,encoding:'utf8',maxBuffer:8*1024*1024});
 browser=await puppeteer.launch({executablePath:process.env.MICV_CHROME_PATH||undefined,args:['--no-sandbox','--disable-dev-shm-usage']});
});
after(async()=>{await browser?.close();});
async function pagina(old=false){
 const p=await browser.newPage();await p.evaluateOnNewDocument(()=>{try{localStorage.setItem('jz-cookies','1');}catch{}});await p.setViewport({width:390,height:844});p.setDefaultTimeout(8000);const errores=[];p.on('pageerror',e=>errores.push(e.message));await p.setRequestInterception(true);
 p.on('request',async r=>{
  const u=new URL(r.url());if(r.isNavigationRequest())return r.respond({status:200,contentType:'text/html',body:old?restaurado:normal});
  if(/^\/(js|css|vendor|fonts)\//.test(u.pathname)){
   const file=path.resolve(root,'public','.'+u.pathname);if(!file.startsWith(path.join(root,'public')+path.sep))return r.abort();
   try{return r.respond({status:200,contentType:u.pathname.endsWith('.js')?'application/javascript':u.pathname.endsWith('.css')?'text/css':'font/woff2',body:await fs.readFile(file)});}catch{return r.abort();}
  }return r.respond({status:204,body:''});
 });await p.goto('http://solicitud.test/formulario',{waitUntil:'networkidle0'});await p.waitForSelector('#scv-progress button').catch(async()=>{throw Error(JSON.stringify({errores,scripts:await p.$$eval('script[src]',els=>els.map(e=>e.src))}));});await p.click('#scv-next');await p.waitForFunction(()=>document.getElementById('scv-step-count').textContent.startsWith('Paso 2 '));return{p,errores};
}
async function estado(p){return p.evaluate(()=>({oculto:document.getElementById('camposExtra').classList.contains('hidden'),campos:['fFN','fMuni','fDepto'].map(id=>{const e=document.getElementById(id);return{required:e.required,disabled:e.disabled,value:e.value};}),datos:Object.fromEntries(new FormData(document.getElementById('scv-form'))),paso:document.getElementById('scv-step-count').textContent}));}
test('pasaporte muestra y exige los datos manuales antes de avanzar en el formulario real',async()=>{
 const {p,errores}=await pagina();try{
  assert.equal((await estado(p)).oculto,true);await p.select('#scv-tipo','pasaporte');let e=await estado(p);assert.equal(e.oculto,false);assert.ok(e.campos.every(c=>c.required&&!c.disabled));
  await p.type('[name=numero_documento]','A1234567');await p.type('[name=primer_nombre]','María');await p.type('[name=primer_apellido]','Prueba');await p.select('#fNacSel','NI');await p.click('#scv-next');assert.match((await estado(p)).paso,/Paso 2/);
  await p.$eval('#fFN',e=>{e.value='1998-05-15';e.dispatchEvent(new Event('input',{bubbles:true}));});await p.type('#fMuni','Matagalpa');await p.type('#fDepto','Matagalpa');await p.click('#scv-next');assert.match((await estado(p)).paso,/Paso 3/,JSON.stringify(await p.$$eval('[data-scv-step="Datos personales"] input,[data-scv-step="Datos personales"] select',els=>els.filter(e=>!e.checkValidity()).map(e=>({name:e.name,id:e.id,value:e.value,mensaje:e.validationMessage})))));assert.deepEqual(errores,[]);
 }finally{await p.close();}
});
test('cambiar entre pasaporte y cédula conserva lo escrito sin enviar campos automáticos ocultos',async()=>{
 const {p,errores}=await pagina();try{
  await p.select('#scv-tipo','pasaporte');await p.$eval('#fFN',e=>e.value='1998-05-15');await p.type('#fMuni','Matagalpa');await p.type('#fDepto','Matagalpa');await p.select('#scv-tipo','cedula');let e=await estado(p);assert.equal(e.oculto,true);assert.ok(e.campos.every(c=>c.disabled&&!c.required));assert.ok(!('fecha_nacimiento'in e.datos));
  await p.select('#scv-tipo','pasaporte');e=await estado(p);assert.deepEqual(e.campos.map(c=>c.value),['1998-05-15','Matagalpa','Matagalpa']);await p.select('#fPais','CR');e=await estado(p);assert.equal(e.oculto,false);assert.ok(e.campos.every(c=>c.required&&!c.disabled));assert.deepEqual(errores,[]);
 }finally{await p.close();}
});
test('al volver con datos conservados, el pasaporte mantiene visibles los campos completos',async()=>{
 const {p,errores}=await pagina(true);try{const e=await estado(p);assert.equal(e.oculto,false);assert.equal(e.datos.tipo_documento,'pasaporte');assert.deepEqual(e.campos.map(c=>c.value),['1998-05-15','Matagalpa','Matagalpa']);assert.ok(e.campos.every(c=>c.required&&!c.disabled));assert.deepEqual(errores,[]);}finally{await p.close();}
});
