(()=>{
'use strict';
const root=document.getElementById('tt-visor-flv');if(!root)return;
const form=document.getElementById('tt-flv-form'),prepare=document.getElementById('tt-flv-preparar'),stop=document.getElementById('tt-flv-detener'),video=document.getElementById('tt-flv-video'),status=document.getElementById('tt-flv-estado'),data=document.getElementById('tt-flv-datos');
let engine=null,ticket=null,generation=0,timer=null,watchdog=null,busy=false;
async function post(url,body){
 const r=await fetch(url,{method:'POST',body,headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},signal:AbortSignal.timeout(12000)});
 if(!r.ok||r.redirected)throw Error(r.status===429?'Espere antes de preparar otro video.':'No se pudo preparar la fuente. Revise el enlace y la sesión.');return r.json();
}
function close(){
 clearTimeout(timer);clearInterval(watchdog);timer=null;watchdog=null;
 if(engine){engine.destroy();engine=null;}video.pause();video.removeAttribute('src');video.load();video.hidden=true;
}
async function detener(mensaje='Visor detenido. La captura de comentarios continúa.'){
 generation++;close();const old=ticket;ticket=null;stop.disabled=true;status.textContent=mensaje;
 if(old?.detener_url)try{await post(old.detener_url);}catch{}
}
function reproducir(url,seq){
 video.hidden=false;let last=Date.now(),position=-1;
 watchdog=setInterval(()=>{
  if(seq!==generation)return;
  if(video.readyState>=2&&video.currentTime>position+.01){position=video.currentTime;last=Date.now();}
  else if(!video.paused&&Date.now()-last>15000)detener('El video no entregó imágenes durante 15 segundos. Prepare un enlace vigente; el chat continúa por separado.');
  else if(position<0&&Date.now()-last>15000)detener('El origen no entregó imágenes. Revise el enlace; el chat continúa por separado.');
 },1000);
 if(window.Hls?.isSupported()){
  engine=new Hls({enableWorker:false,maxBufferLength:12,backBufferLength:6});
  engine.on(Hls.Events.MANIFEST_PARSED,()=>video.play().catch(()=>{if(seq===generation)status.textContent='Video preparado. Pulse Play para comenzar.';}));
  engine.on(Hls.Events.ERROR,(_,d)=>{if(d.fatal&&seq===generation)detener('No se pudo reproducir el video adaptado. Revise el origen o prepare un enlace vigente.');});
  engine.attachMedia(video);engine.loadSource(url);
 }else if(video.canPlayType('application/vnd.apple.mpegurl')){video.src=url;video.play().catch(()=>{status.textContent='Video preparado. Pulse Play para comenzar.';});}
 else detener('Este navegador no admite el video HLS preparado.');
}
async function iniciar(fuente,manual){
 if(busy)return;busy=true;prepare.disabled=true;await detener();const seq=++generation;
 const started=Date.now();let reproduciendo=false;status.textContent='Solicitando el adaptador de video…';
 try{
  const nuevo=await post(manual?root.dataset.crear:fuente.activar_url,manual?new FormData(form):undefined);
  if(seq!==generation){try{await post(nuevo.detener_url);}catch{}return;}
  ticket=nuevo;stop.disabled=false;
  async function poll(){
   if(seq!==generation||!ticket)return;
   try{
    const r=await fetch(ticket.estado_url,{headers:{Accept:'application/json'},cache:'no-store',signal:AbortSignal.timeout(8000)});
    if(seq!==generation)return;
    if(!r.ok||r.redirected)throw Error('La vista caducó. Prepare nuevamente el enlace.');
    const d=await r.json();if(seq!==generation)return;status.textContent=d.mensaje;data.textContent=JSON.stringify(d,null,2);
    if(d.estado==='error'){await detener(d.mensaje);return;}
    if(d.disponible&&!reproduciendo){reproduciendo=true;reproducir(ticket.manifest_url,seq);}
    if(!reproduciendo&&Date.now()-started>25000){await detener('El video no estuvo listo en 25 segundos. Revise micv-tiktok, el cupo del adaptador y la respuesta del origen.');return;}
    if(d.estado==='finalizado')return;
    if(seq===generation)timer=setTimeout(poll,1500);
   }catch(e){if(seq===generation)await detener(e.message||'No se pudo consultar el adaptador.');}
  }
  await poll();
 }catch(e){if(seq===generation)status.textContent=e.message||'No se pudo iniciar el visor.';}
 finally{busy=false;prepare.disabled=false;}
}
form.addEventListener('submit',e=>{e.preventDefault();iniciar(null,true);});
stop.addEventListener('click',()=>detener());
video.addEventListener('ended',()=>{clearInterval(watchdog);watchdog=null;});
window.addEventListener('micv:video-flv',e=>iniciar(e.detail,false));
window.addEventListener('pagehide',()=>{generation++;close();});
})();
