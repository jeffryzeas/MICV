'use strict';
const {test,before,after}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const os=require('node:os');
const path=require('node:path');
const http=require('node:http');
const {execFileSync}=require('node:child_process');
const puppeteer=require('puppeteer');
const root=path.resolve(__dirname,'../..');
let browser,dir,server,origin;
const html=(url='fixture.m3u8',available=true)=>`<meta name="csrf-token" content="fixture"><div id="tt-reproductor" data-loading-timeout="1000" data-disponible="${available?'1':'0'}" data-url="${url}" data-diagnostico="/probe"><video muted playsinline></video><div data-tt-video-empty><strong></strong><span></span></div><p data-tt-video-message></p><span data-tt-player-status></span><button data-tt-play>Reproducir LIVE</button><button data-tt-stop>Detener vista</button><button data-tt-probe>Probar señal</button></div>`;
before(async()=>{
 dir=await fs.mkdtemp(path.join(os.tmpdir(),'micv-hls-'));
 execFileSync('ffmpeg',['-loglevel','error','-f','lavfi','-i','testsrc2=size=320x568:rate=15','-t','5','-an','-c:v','libx264','-preset','ultrafast','-pix_fmt','yuv420p','-g','15','-hls_time','1','-hls_list_size','0','-hls_segment_filename',path.join(dir,'seg%02d.ts'),path.join(dir,'index.m3u8')]);
 server=http.createServer(async(req,res)=>{
  if(req.url==='/'){res.setHeader('Content-Type','text/html');return res.end(html('/index.m3u8'));}
  if(!/^\/(index\.m3u8|seg\d+\.ts)$/.test(req.url)){res.statusCode=404;return res.end();}
  res.setHeader('Content-Type',req.url.endsWith('.ts')?'video/mp2t':'application/vnd.apple.mpegurl');res.end(await fs.readFile(path.join(dir,req.url.slice(1))));
 });await new Promise(r=>server.listen(0,'127.0.0.1',r));origin=`http://127.0.0.1:${server.address().port}`;
 browser=await puppeteer.launch({executablePath:process.env.MICV_CHROME_PATH||undefined,headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});
});
after(async()=>{await browser?.close();await new Promise(r=>server?.close(r));if(dir)await fs.rm(dir,{recursive:true,force:true});});
async function fake({available=true}={}){
 const p=await browser.newPage();await p.setContent(html('fixture.m3u8',available));
 await p.evaluate(()=>{window.engines=[];window.Hls=class{
  static isSupported(){return true;}static Events={MANIFEST_PARSED:'manifest',ERROR:'error'};static ErrorTypes={NETWORK_ERROR:'network',MEDIA_ERROR:'media'};
  constructor(){this.handlers={};engines.push(this);}on(event,handler){this.handlers[event]=handler;}attachMedia(){}loadSource(url){this.url=url;}destroy(){this.destroyed=true;}recoverMediaError(){}
 };});await p.addScriptTag({path:path.join(root,'public/js/tiktok-player.js')});return p;
}
test('no queda cargando sin cuadros aunque el origen repita waiting; reintento limitado',async()=>{
 const p=await fake();try{
  await p.click('[data-tt-play]');await p.evaluate(()=>{window.waiting=setInterval(()=>document.querySelector('video').dispatchEvent(new Event('waiting')),100);});
  await p.waitForFunction(()=>document.getElementById('tt-reproductor').dataset.playback==='error',{timeout:2600});
  assert.match(await p.$eval('[data-tt-video-message]',e=>e.textContent),/no entregó imágenes/);
  await p.waitForFunction(()=>engines.length===2,{timeout:4000});await p.click('[data-tt-stop]');
  assert.equal(await p.$eval('#tt-reproductor',e=>e.dataset.playback),'idle');assert.match(await p.$eval('[data-tt-video-message]',e=>e.textContent),/comentarios continúan/);
 }finally{await p.close();}
});
test('renovación de URL en la misma sala reinicia la señal y detener no se revierte al actualizar',async()=>{
 const p=await fake();try{
  await p.click('[data-tt-play]');await p.evaluate(()=>dispatchEvent(new CustomEvent('tiktok:video',{detail:{disponible:true,url:'fixture.m3u8?v=nueva',diagnostico:'/probe'}})));
  assert.equal(await p.evaluate(()=>engines.length),2);assert.equal(await p.evaluate(()=>engines[0].destroyed),true);
  assert.equal(await p.evaluate(()=>engines[1].url),'fixture.m3u8?v=nueva');
  await p.click('[data-tt-stop]');await p.evaluate(()=>dispatchEvent(new CustomEvent('tiktok:video',{detail:{disponible:true,url:'fixture.m3u8?v=otra'}})));
  assert.equal(await p.evaluate(()=>engines.length),2);
 }finally{await p.close();}
});
test('error de sesión es claro y no ocasiona reintentos automáticos',async()=>{
 const p=await fake();try{await p.click('[data-tt-play]');await p.evaluate(()=>engines[0].handlers.error(null,{fatal:true,type:'network',response:{code:403}}));
  assert.match(await p.$eval('[data-tt-video-message]',e=>e.textContent),/iniciar sesión/);assert.equal(await p.$eval('[data-tt-play]',e=>e.hidden),false);
 }finally{await p.close();}
});
test('se habilita diagnóstico al aparecer una sala después de entrar sin señal',async()=>{
 const p=await fake({available:false});try{await p.evaluate(()=>dispatchEvent(new CustomEvent('tiktok:video',{detail:{disponible:true,url:'nueva',diagnostico:'/probe'}})));assert.equal(await p.$eval('[data-tt-probe]',e=>e.disabled),false);}finally{await p.close();}
});
test('HLS real local entrega cuadros y avanza en Chromium con el reproductor de producción',async()=>{
 const p=await browser.newPage();const errors=[];p.on('pageerror',e=>errors.push(e.message));try{
  await p.goto(origin,{waitUntil:'domcontentloaded'});await p.$eval('#tt-reproductor',e=>e.dataset.loadingTimeout='10000');
  await p.addScriptTag({path:path.join(root,'public/vendor/hls.min.js')});await p.addScriptTag({path:path.join(root,'public/js/tiktok-player.js')});await p.click('[data-tt-play]');
  await p.waitForFunction(()=>document.querySelector('video').currentTime>.15&&document.querySelector('video').videoWidth===320,{timeout:15000});
  assert.equal(await p.$eval('#tt-reproductor',e=>e.dataset.playback),'playing');assert.deepEqual(errors,[]);
 }finally{await p.close();}
});
