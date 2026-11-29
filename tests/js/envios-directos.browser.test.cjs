'use strict';
const {test,before,after}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const puppeteer=require('puppeteer');
const root=path.resolve(__dirname,'../..');
let browser,html;
before(async()=>{
 html=execFileSync(process.env.MICV_PHP_BIN||'php',[path.join(root,'tests/browser/telegram-qr.php'),'envio'],{cwd:root,env:{...process.env,APP_ENV:'testing',DB_CONNECTION:'sqlite',DB_DATABASE:':memory:',DB_URL:'',CACHE_STORE:'array',SESSION_DRIVER:'array',APP_KEY:'base64:'+Buffer.from('x'.repeat(32)).toString('base64')},maxBuffer:4*1024*1024}).toString();
 browser=await puppeteer.launch({executablePath:process.env.MICV_CHROME_PATH||undefined,headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});
});
after(async()=>{await browser?.close();});
async function pagina({fallo=false}={}){
 const p=await browser.newPage();p.setDefaultTimeout(10000);await p.setViewport({width:1440,height:1050});await p.evaluateOnNewDocument(()=>{try{localStorage.setItem('jz-cookies','1')}catch{}});const estado={consultas:0,envios:[],dialogos:[],errores:[]};
 p.on('pageerror',e=>estado.errores.push(e.message));
 p.on('dialog',async d=>{estado.dialogos.push(d.type());await d.accept()});
 await p.setRequestInterception(true);
 p.on('request',async r=>{
  const u=new URL(r.url());
  if(u.pathname==='/telegram-cv/nuevo'&&r.isNavigationRequest())return r.respond({status:200,contentType:'text/html',body:html});
  if(u.pathname.endsWith('/confirmar-destinatario')){estado.consultas++;return r.respond({status:fallo?422:200,contentType:'application/json',body:JSON.stringify(fallo?{errors:{telefono:['No se pudo comprobar el número.']}}:{titulo:'¿Enviar a este número de Telegram?',resumen:'+50588881111 · Empresa de prueba.',confirmacion:'prueba-firmada'})});}
  if(u.pathname==='/telegram-cv/enviar'){estado.envios.push(r.postData());return r.respond({status:200,contentType:'text/html',body:'<p id="resultado">En cola</p>'});}
  if(u.pathname.startsWith('/js/')||u.pathname.startsWith('/vendor/')||u.pathname.startsWith('/css/')||u.pathname.startsWith('/fonts/')){
   const file=path.resolve(root,'public','.'+u.pathname);if(!file.startsWith(path.join(root,'public')+path.sep))return r.abort();
   try{return r.respond({status:200,contentType:u.pathname.endsWith('.js')?'application/javascript':u.pathname.endsWith('.css')?'text/css':'font/woff2',body:await fs.readFile(file)});}catch{return r.abort();}
  }
  return r.respond({status:200,contentType:'text/html',body:''});
 });
 await p.goto('http://qr.example.test/telegram-cv/nuevo',{waitUntil:'domcontentloaded'});
 await p.waitForFunction(()=>typeof window.jzAlerta==='function');
 await p.type('#tgcv-destino','+50588881111');await p.type('#tgcv-contacto','Empresa');await p.click('[name=tipo][value=mensaje]');await p.type('#tgcv-mensaje','Saludos cordiales.');
 return {p,estado};
}
test('Una confirmación envía sin borrador ni aviso de cambios sin guardar en el Blade real',async()=>{
 const {p,estado}=await pagina();try{
  await p.click('form[data-envio-directo] button[type=submit]');await p.waitForSelector('.swal2-confirm',{visible:true});
  assert.match(await p.$eval('.swal2-html-container',e=>e.textContent),/\+50588881111/);
  await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),p.evaluate(()=>Swal.clickConfirm())]);await p.waitForSelector('#resultado');
  assert.equal(estado.consultas,1);assert.equal(estado.envios.length,1);assert.match(estado.envios[0],/confirmacion_envio=prueba-firmada/);assert.deepEqual(estado.dialogos,[]);assert.deepEqual(estado.errores,[]);
 }finally{await p.close()}
});
test('Cancelar permite volver a confirmar y no crea ningún envío',async()=>{
 const {p,estado}=await pagina();try{
  const boton='form[data-envio-directo] button[type=submit]';await p.click(boton);await p.waitForSelector('.swal2-cancel',{visible:true});await p.evaluate(()=>Swal.clickCancel());await p.waitForFunction(()=>!document.querySelector('form[data-envio-directo] button[type=submit]').disabled);
  assert.equal(estado.envios.length,0);await p.waitForSelector('.swal2-container',{hidden:true});await p.click(boton);await p.waitForSelector('.swal2-confirm',{visible:true});assert.equal(estado.consultas,2);await p.evaluate(()=>Swal.clickCancel());assert.deepEqual(estado.errores,[]);
 }finally{await p.close()}
});
test('Un destinatario no comprobado muestra el error y permite corregir el formulario',async()=>{
 const {p,estado}=await pagina({fallo:true});try{
  await p.click('form[data-envio-directo] button[type=submit]');await p.waitForFunction(()=>document.querySelector('[data-envio-error]')?.textContent.includes('comprobar'));
  assert.equal(estado.envios.length,0);assert.equal(await p.$eval('form[data-envio-directo] button[type=submit]',e=>e.disabled),false);assert.equal(await p.$('.swal2-popup'),null);assert.deepEqual(estado.errores,[]);
 }finally{await p.close()}
});
