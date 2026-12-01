'use strict';
const {test,before,after}=require('node:test');
const assert=require('node:assert/strict');
const path=require('node:path');
const fs=require('node:fs/promises');
const os=require('node:os');
const http=require('node:http');
const {execFileSync}=require('node:child_process');
const puppeteer=require('puppeteer');
const root=path.resolve(__dirname,'../..');let browser,dir,server,origin;
function html(){return `<meta name="csrf-token" content="fixture"><div id="tt-diagnostico" data-url="/diagnostico"><form id="tt-diag-form"><select name="usuario"><option value="demo">demo</option></select><button id="tt-diag-iniciar">Comprobar</button></form><button id="tt-diag-descargar" disabled>Descargar</button><p id="tt-diag-estado"></p><progress id="tt-diag-progreso"></progress><dl id="tt-diag-entorno"></dl><div id="tt-diag-resultados"></div></div><section id="tt-visor-flv" data-crear="/crear"><form id="tt-flv-form"><input name="video_url" value="https://edge.tiktokcdn.com/fixture.flv?sign=SECRETO"><button id="tt-flv-preparar">Preparar</button></form><button id="tt-flv-detener" disabled>Detener</button><p id="tt-flv-estado"></p><pre id="tt-flv-datos"></pre><video id="tt-flv-video" controls muted playsinline hidden></video></section>`;}
const events=[{v:1,tipo:'inicio',usuario:'demo',python:'3.12',tiktoklive:'7.0.1',consultas:4},{v:1,tipo:'respuesta',etapa:'live_html',http:200,resultado:'html_sin_perfil',mensaje:'HTML sin perfil',error_json:{mensaje:'Expecting value',linea:1,columna:1,posicion:0},texto_html:'<img src=x onerror="window.inyectado=true">Please wait',sha256_respuesta:'a'.repeat(64)},{v:1,tipo:'fin',mensaje:'Comprobación terminada.'}];
before(async()=>{
 dir=await fs.mkdtemp(path.join(os.tmpdir(),'micv-diagnostico-'));
 execFileSync('ffmpeg',['-loglevel','error','-f','lavfi','-i','testsrc2=size=320x568:rate=15','-t','4','-an','-c:v','libx264','-threads','1','-preset','ultrafast','-g','15','-hls_time','1','-hls_list_size','0','-hls_segment_filename',path.join(dir,'seg-%06d.ts'),path.join(dir,'index.m3u8')]);
 server=http.createServer(async(req,res)=>{
  if(req.url==='/'){res.setHeader('Content-Type','text/html');return res.end(html());}
  if(req.url==='/diagnostico'){res.setHeader('Content-Type','application/x-ndjson');res.write(JSON.stringify(events[0])+'\n');return setTimeout(()=>res.end(events.slice(1).map(e=>JSON.stringify(e)+'\n').join('')),20);}
  const json=d=>{res.setHeader('Content-Type','application/json');res.end(JSON.stringify(d));};
  if(req.url==='/crear')return json({id:'fixture',estado_url:origin+'/estado',manifest_url:origin+'/index.m3u8',detener_url:origin+'/detener'});
  if(req.url==='/estado')return json({estado:'finalizado',mensaje:'Fuente terminada. Búfer disponible.',disponible:true});
  if(req.url==='/detener')return json({ok:true});
  if(/^\/(index\.m3u8|seg-\d+\.ts)$/.test(req.url)){res.setHeader('Content-Type',req.url.endsWith('.ts')?'video/mp2t':'application/vnd.apple.mpegurl');return res.end(await fs.readFile(path.join(dir,req.url.slice(1))));}
  res.statusCode=404;res.end();
 });await new Promise(r=>server.listen(0,'127.0.0.1',r));origin=`http://127.0.0.1:${server.address().port}`;
 browser=await puppeteer.launch({executablePath:process.env.MICV_CHROME_PATH||undefined,args:['--no-sandbox','--disable-dev-shm-usage']});
});
after(async()=>{await browser?.close();await new Promise(r=>server?.close(r));await fs.rm(dir,{recursive:true,force:true});});
async function page(){const p=await browser.newPage();await p.goto(origin);return p;}
test('diagnóstico incremental muestra posición JSON y HTML inerte sin inyección',async()=>{
 const p=await page();try{await p.addScriptTag({path:path.join(root,'public/js/tiktok-diagnostico.js')});await p.click('#tt-diag-iniciar');await p.waitForFunction(()=>document.getElementById('tt-diag-estado').textContent==='Comprobación terminada.');
 assert.match(await p.$eval('#tt-diag-resultados',e=>e.textContent),/línea 1, columna 1, posición 0/);assert.equal(await p.evaluate(()=>window.inyectado),undefined);assert.equal(await p.$$eval('#tt-diag-resultados img',e=>e.length),0);assert.equal(await p.$eval('#tt-diag-descargar',e=>e.disabled),false);
 }finally{await p.close();}
});
test('respuesta incompleta y denegación no se presentan como diagnóstico completo',async()=>{
 const p=await page();try{await p.evaluate(e=>window.fetch=async()=>new Response(JSON.stringify(e)+'\n',{headers:{'Content-Type':'application/x-ndjson'}}),events[1]);await p.addScriptTag({path:path.join(root,'public/js/tiktok-diagnostico.js')});await p.click('#tt-diag-iniciar');await p.waitForFunction(()=>document.getElementById('tt-diag-estado').textContent.includes('incompleto'));assert.equal(await p.$eval('#tt-diag-descargar',e=>e.disabled),false);
 await p.evaluate(()=>window.fetch=async()=>new Response('',{status:403}));await p.click('#tt-diag-iniciar');await p.waitForFunction(()=>document.getElementById('tt-diag-estado').textContent.includes('No se pudo iniciar'));assert.equal(await p.$eval('#tt-diag-descargar',e=>e.disabled),true);
 }finally{await p.close();}
});
test('nuevo visor reproduce HLS real y detener libera el reproductor',async()=>{
 const p=await page();const errors=[];p.on('pageerror',e=>errors.push(e.message));try{await p.addScriptTag({path:path.join(root,'public/vendor/hls.min.js')});await p.addScriptTag({path:path.join(root,'public/js/tiktok-flv.js')});await p.click('#tt-flv-preparar');await p.waitForFunction(()=>{const v=document.getElementById('tt-flv-video');return v.videoWidth>0&&v.currentTime>.2;},{timeout:15000});
 assert.equal(await p.$eval('#tt-flv-video',e=>e.videoWidth),320);assert.doesNotMatch(await p.$eval('#tt-flv-datos',e=>e.textContent),/SECRETO/);await p.click('#tt-flv-detener');assert.equal(await p.$eval('#tt-flv-video',e=>e.hidden),true);assert.match(await p.$eval('#tt-flv-estado',e=>e.textContent),/captura de comentarios continúa/);assert.deepEqual(errors,[]);
 }finally{await p.close();}
});
test('error fatal HLS detiene consultas y conserva el motivo visible',async()=>{
 const p=await page();try{await p.evaluate(()=>{window.Hls=class{static isSupported(){return true;}static Events={MANIFEST_PARSED:'manifest',ERROR:'error'};constructor(){window.motor=this;this.handlers={};}on(e,h){this.handlers[e]=h;}attachMedia(){}loadSource(){}destroy(){this.destruido=true;}};});await p.addScriptTag({path:path.join(root,'public/js/tiktok-flv.js')});await p.click('#tt-flv-preparar');await p.waitForFunction(()=>window.motor);await p.evaluate(()=>motor.handlers.error(null,{fatal:true}));await p.waitForFunction(()=>document.getElementById('tt-flv-estado').textContent.includes('No se pudo reproducir'));assert.equal(await p.evaluate(()=>motor.destruido),true);assert.equal(await p.$eval('#tt-flv-video',e=>e.hidden),true);
 }finally{await p.close();}
});
