(() => {
    'use strict';
    const root = document.getElementById('tt-reproductor');
    if (!root) return;
    const video=root.querySelector('video'),play=root.querySelector('[data-tt-play]'),stop=root.querySelector('[data-tt-stop]'),message=root.querySelector('[data-tt-video-message]'),label=root.querySelector('[data-tt-player-status]');
    const empty=root.querySelector('[data-tt-video-empty]');
    const limite=Math.max(1000,Number(root.dataset.loadingTimeout)||18000);
    let hls=null,source=null,intent=false,info={},retryTimer=null,watchdog=null,failures=0,recovered=false,lastError='',lastProgress=0,lastTime=0,probing=false;
    function phase(value,text){
        root.dataset.playback=value;
        if(text)message.textContent=text;
        if(label)label.textContent={idle:'Señal pública',waiting:'En espera',loading:'Conectando',playing:'Reproduciendo',paused:'En pausa',error:'Sin reproducción'}[value]||value;
        if(empty){const title=empty.querySelector('strong'),detail=empty.querySelector('span');if(title)title.textContent=value==='loading'?'Conectando la transmisión':value==='error'?'No llegaron imágenes':'Vista del LIVE';if(detail)detail.textContent=value==='loading'?'Comprobando que la señal entregue video…':value==='error'?'Puede reintentar o abrir el LIVE en TikTok. Los comentarios siguen capturándose.':'La señal aparecerá cuando TikTok la entregue.';}
    }
    function buttons(){play.disabled=!info.disponible;play.hidden=intent&&['loading','playing'].includes(root.dataset.playback);if(stop)stop.hidden=!intent;const probe=root.querySelector('[data-tt-probe]');if(probe)probe.disabled=probing||!info.diagnostico;}
    function close(){
        clearTimeout(retryTimer);retryTimer=null;clearInterval(watchdog);watchdog=null;source=null;
        const previous=hls;hls=null;if(previous)previous.destroy();video.pause();video.removeAttribute('src');video.load();
    }
    function failure(text,retry=false){
        close();lastError=text;phase('error',text);
        if(retry&&intent&&info.disponible&&failures<3){const delay=[2000,5000,10000][failures++];retryTimer=setTimeout(()=>{retryTimer=null;if(intent&&info.disponible)start(info.url);},delay);}
        else intent=false;
        buttons();
    }
    function vigilar(){
        lastProgress=performance.now();lastTime=video.currentTime||0;
        watchdog=setInterval(()=>{
            if(!intent||!source||document.hidden)return;
            const now=performance.now(),t=video.currentTime||0;
            if(t>lastTime+.03&&video.readyState>=2&&video.videoWidth>0){lastTime=t;lastProgress=now;if(root.dataset.playback!=='playing'){phase('playing','Señal pública en reproducción. Puede activar el sonido.');buttons();}return;}
            if(video.paused&&root.dataset.playback==='paused')return;
            if(['loading','playing'].includes(root.dataset.playback)&&now-lastProgress>limite){
                failure('La señal no entregó imágenes dentro del tiempo de espera. Reintente o pruebe la señal; la captura de comentarios continúa.',true);
            }
        },500);
    }
    function start(url){
        if(!url||url===source)return;
        close();source=url;lastError='';phase('loading','Conectando la señal pública…');buttons();vigilar();
        if(window.Hls?.isSupported()){
            const engine=new Hls({enableWorker:false,maxBufferLength:15,backBufferLength:15,manifestLoadingTimeOut:10000,levelLoadingTimeOut:10000,fragLoadingTimeOut:15000,manifestLoadingMaxRetry:1,levelLoadingMaxRetry:1,fragLoadingMaxRetry:1});hls=engine;
            engine.on(Hls.Events.MANIFEST_PARSED,()=>{if(hls!==engine)return;video.play().catch(()=>{phase('paused','Pulse Play en los controles para comenzar.');buttons();});});
            engine.on(Hls.Events.ERROR,(_,d)=>{
                if(hls!==engine||!d.fatal)return;
                const status=d.response?.code||d.networkDetails?.status;
                if([401,403].includes(status)){failure('La sesión no permite consultar esta señal. Vuelva a iniciar sesión.');return;}
                if(status===410){failure('El LIVE terminó o la captura está pausada. La vista se actualizará al detectar otra sala.');return;}
                if(d.type===Hls.ErrorTypes.MEDIA_ERROR&&!recovered){recovered=true;engine.recoverMediaError();return;}
                failure(d.details?.toLowerCase().includes('codec')?'La señal usa un códec que este navegador no puede reproducir. Abra el LIVE en TikTok.':'No se pudo leer la señal pública. Puede reintentar o abrir el LIVE en TikTok.',d.type===Hls.ErrorTypes.NETWORK_ERROR);
            });
            engine.attachMedia(video);engine.loadSource(url);
        }else if(video.canPlayType('application/vnd.apple.mpegurl')){
            video.src=url;video.play().catch(()=>{phase('paused','Pulse Play en los controles para comenzar.');buttons();});
        }else failure('Este navegador no admite HLS. Abra el LIVE en TikTok.');
    }
    function update(d){
        const changed=info.url!==d?.url;info=d||{};
        if(changed){lastError='';failures=0;recovered=false;}
        if(!info.disponible){if(source)close();phase('waiting',info.mensaje||'Esperando una señal pública compatible.');}
        else if(intent&&!retryTimer)start(info.url);
        else if(!intent&&!lastError)phase('idle',info.mensaje||'Señal pública disponible. Pulse Reproducir LIVE.');
        buttons();
    }
    play.addEventListener('click',()=>{intent=true;failures=0;recovered=false;lastError='';close();start(info.url);});
    stop?.addEventListener('click',()=>{intent=false;lastError='';close();phase('idle','Vista detenida. El monitoreo y los comentarios continúan.');buttons();});
    video.addEventListener('playing',()=>{if(!intent||!source)return;lastProgress=performance.now();if(video.videoWidth>0){phase('playing','Señal pública en reproducción. Puede activar el sonido.');buttons();}});
    video.addEventListener('waiting',()=>{if(intent&&source){phase('loading','Cargando la señal…');buttons();}});
    video.addEventListener('pause',()=>{if(intent&&source&&!video.ended){phase('paused','Reproducción en pausa. La captura de comentarios continúa.');buttons();}});
    video.addEventListener('ended',()=>{if(intent)failure('La señal terminó. Espere a la próxima sala o abra el LIVE en TikTok.');});
    video.addEventListener('error',()=>{if(intent&&!hls&&source)failure('El navegador no pudo reproducir esta señal. Puede abrir el LIVE en TikTok.');});
    root.querySelector('[data-tt-probe]')?.addEventListener('click',async e=>{
        const b=e.currentTarget;if(!info.diagnostico)return;probing=true;buttons();message.textContent='Comprobando el manifiesto de la señal…';
        try{const r=await fetch(info.diagnostico,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},signal:AbortSignal.timeout(15000)});if(r.redirected||!r.ok)throw Error();const d=await r.json();message.textContent=d.mensaje;root.dataset.diagnosticoResultado=d.codigo;}
        catch{message.textContent='No se pudo completar la prueba. Revise su sesión y la conexión del VPS.';}finally{probing=false;buttons();}
    });
    window.addEventListener('tiktok:video',e=>update(e.detail));
    update({disponible:root.dataset.disponible==='1',url:root.dataset.url,diagnostico:root.dataset.diagnostico,mensaje:message.textContent});
    window.addEventListener('pagehide',()=>{intent=false;close();});
})();
