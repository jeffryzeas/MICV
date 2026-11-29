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
 html=execFileSync(process.env.MICV_PHP_BIN||'php',[path.join(root,'tests/browser/telegram-qr.php')],{cwd:root,env:{...process.env,APP_ENV:'testing',DB_CONNECTION:'sqlite',DB_DATABASE:':memory:',DB_URL:'',CACHE_STORE:'array',SESSION_DRIVER:'array',APP_KEY:'base64:'+Buffer.from('x'.repeat(32)).toString('base64')},maxBuffer:4*1024*1024}).toString();
 browser=await puppeteer.launch({executablePath:process.env.MICV_CHROME_PATH||undefined,headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});
});
after(async()=>{await browser?.close();});
async function pagina({legacy=false,library=true}={}) {
 const p=await browser.newPage(),errors=[];p.on('pageerror',e=>errors.push(e.message));
 const status={value:{estado:'en_cola',qr_url:null,restante:0,espera:true},calls:0,other:[]};
 await p.setRequestInterception(true);
 p.on('request',async r=>{
  const u=new URL(r.url());
  if(['data:','blob:'].includes(u.protocol))return r.continue();
  if(u.pathname.includes('/cuenta/qr/')){status.calls++;return r.respond({status:200,contentType:'application/json',headers:{'Access-Control-Allow-Origin':'*'},body:JSON.stringify(status.value)});}
  if(u.pathname.startsWith('/css/')||u.pathname.startsWith('/fonts/')||u.pathname==='/favicon.svg'){
   const file=path.resolve(root,'public','.'+u.pathname);
   if(!file.startsWith(path.join(root,'public')+path.sep))return r.abort();
   try{return r.respond({status:200,contentType:u.pathname.endsWith('.css')?'text/css':u.pathname.endsWith('.svg')?'image/svg+xml':'font/woff2',body:await fs.readFile(file)});}catch{return r.abort();}
  }
  status.other.push(u.pathname);return r.abort();
 });
 // Se conserva el DOM de la plantilla real; solo se aísla del resto de scripts de la aplicación.
 let contenido=html.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'');
 if(legacy)contenido=contenido.replace('id="tgcv-qr-status" data-qr-status','id="text-sm font-semibold text-center text-azul-800"');
 await p.setContent(contenido,{waitUntil:'domcontentloaded'});
 if(library)await p.addScriptTag({path:path.join(root,'public/vendor/qr-code-styling.min.js')});
 await p.addScriptTag({path:path.join(root,'public/js/telegram-cv.js')});
 return {p,status,errors};
}
const token=letter=>'tg://login?token='+letter.repeat(43);
test('Blade real: cola, QR local visible, renovación, caducidad y ninguna excepción',async()=>{
 const {p,status,errors}=await pagina();try{
  await p.waitForFunction(()=>document.getElementById('tgcv-qr-status').textContent.includes('sigue en cola'));
  status.value={estado:'esperando',qr_url:token('A'),restante:45};
  await p.waitForSelector('#tgcv-qr-image img',{timeout:6000});
  await p.waitForFunction(()=>document.querySelector('#tgcv-qr-image img')?.naturalWidth>0);
  assert.match(await p.$eval('#tgcv-qr-image img',e=>e.src),/^blob:/);
  const inicial=await p.$eval('#tgcv-qr-image img',e=>e.src);
  assert.match(await p.$eval('#tgcv-qr-status',e=>e.textContent),/Escanee el QR/);
  status.value={estado:'esperando',qr_url:token('B'),restante:44};
  await p.waitForFunction(url=>document.querySelector('#tgcv-qr-image img')?.src!==url,{},inicial);
  status.value={estado:'caducada',qr_url:null,restante:0,detalle:'La vinculación QR caducó.'};
  await p.waitForFunction(()=>!document.getElementById('tgcv-qr-retry').hidden);
  assert.equal(await p.$('#tgcv-qr-image img'),null);assert.deepEqual(errors,[]);assert.deepEqual(status.other,[]);
 }finally{await p.close();}
});
test('Una vista antigua en caché con el identificador roto también muestra el QR',async()=>{
 const {p,status,errors}=await pagina({legacy:true});try{status.value={estado:'esperando',qr_url:token('C'),restante:40};await p.waitForSelector('#tgcv-qr-image img',{timeout:6000});assert.deepEqual(errors,[]);}finally{await p.close();}
});
test('El panel explica el fallo del proceso en vez de quedar esperando',async()=>{
 const {p,status,errors}=await pagina();try{status.value={estado:'error',qr_url:null,detalle:'El VPS no pudo conectar con los servidores de Telegram. Código de diagnóstico: CONEXION.'};await p.waitForFunction(()=>document.getElementById('tgcv-qr-status').textContent.includes('CONEXION'));assert.equal(await p.$('#tgcv-qr-image img'),null);assert.equal(await p.$eval('#tgcv-qr-retry',e=>e.hidden),false);assert.deepEqual(errors,[]);}finally{await p.close();}
});
test('Si falta la biblioteca de QR, muestra un error recuperable sin excepciones',async()=>{
 const {p,status,errors}=await pagina({library:false});try{status.value={estado:'esperando',qr_url:token('D'),restante:40};await p.waitForFunction(()=>document.getElementById('tgcv-qr-status').textContent.includes('No se cargó el generador'));assert.equal(await p.$eval('#tgcv-qr-retry',e=>e.hidden),false);assert.deepEqual(errors,[]);}finally{await p.close();}
});
