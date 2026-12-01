(() => {
    'use strict';
    const root=document.getElementById('tt-reproductor');if(!root)return;
    const video=root.querySelector('video'),play=root.querySelector('[data-tt-play]'),stop=root.querySelector('[data-tt-stop]'),message=root.querySelector('[data-tt-video-message]'),label=root.querySelector('[data-tt-player-status]'),empty=root.querySelector('[data-tt-video-empty]');
    const limite=Math.max(1000,Number(root.dataset.loadingTimeout)||18000);
    let hls=null,source=null,intent=false,info={},retryTimer=null,watchdog=null,failures=0,recovered=false,lastError='',lastProgress=0,lastTime=0,probing=false;
    let adapter=null,adapterTimer=null,generation=0,preparing=false,fallbackUsed=false,adapted=false;
    function phase(value,text){
        root.dataset.playback=value;if(text)message.textContent=text;
        if(label)label.textContent={idle:'Señal pública',waiting:'En espera',loading:'Conectando',playing:'Reproduciendo',paused:'En pausa',error:'Sin reproducción'}[value]||value;
        if(empty){const title=empty.querySelector('strong'),detail=empty.querySelector('span');if(title)title.textContent=value==='loading'?'Preparando la transmisión':value==='error'?'No llegaron imágenes':'Vista del LIVE';if(detail)detail.textContent=value==='loading'?'Comprobando que la señal entregue video…':value==='error'?'Puede reintentar o consultar Diagnóstico. Los comentarios siguen capturándose.':'La señal aparecerá cuando TikTok la entregue.';}
    }
    function buttons(){play.disabled=!info.disponible;play.hidden=intent&&['loading','playing'].includes(root.dataset.playback);if(stop)stop.hidden=!intent;const probe=root.querySelector('[data-tt-probe]');if(probe)probe.disabled=probing||!info.diagnostico;}
    async function post(url){
        const r=await fetch(url,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]')?.content||''},signal:AbortSignal.timeout(10000)});
        if(r.redirected||!r.ok)throw Error(r.status===429?'Espere antes de volver a preparar esta transmisión.':r.status===410?'La sala dejó de tener una captura activa.':'No se pudo preparar la señal de esta sala. Revise la sesión y el diagnóstico.');return r.json();
    }
    function closeVideo(){
        clearTimeout(retryTimer);retryTimer=null;clearInterval(watchdog);watchdog=null;source=null;
        const previous=hls;hls=null;if(previous)previous.destroy();video.pause();video.removeAttribute('src');video.load();
    }
    function closeAdapter(){generation++;clearTimeout(adapterTimer);adapterTimer=null;preparing=false;const old=adapter;adapter=null;if(old?.detener_url)post(old.detener_url).catch(()=>{});}
    function close(){closeAdapter();closeVideo();}
    function failure(text,retry=false,allowAdaptation=true){
        if(allowAdaptation&&intent&&info.preparar_url&&!fallbackUsed){fallbackUsed=true;preparar();return;}
        const wasAdapted=adapted;close();lastError=text;phase('error',text);
        if(retry&&!wasAdapted&&intent&&info.disponible&&failures<3){const delay=[2000,5000,10000][failures++];retryTimer=setTimeout(()=>{retryTimer=null;if(intent&&info.disponible)iniciar();},delay);}else intent=false;
        buttons();
    }
    function vigilar(){
        lastProgress=performance.now();lastTime=video.currentTime||0;
        watchdog=setInterval(()=>{
            if(!intent||!source||document.hidden)return;
            const now=performance.now(),t=video.currentTime||0;
            if(t>lastTime+.03&&video.readyState>=2&&video.videoWidth>0){lastTime=t;lastProgress=now;if(root.dataset.playback!=='playing'){phase('playing','Transmisión en reproducción. Puede activar el sonido.');buttons();}return;}
            if(video.paused&&root.dataset.playback==='paused')return;
            if(['loading','playing'].includes(root.dataset.playback)&&now-lastProgress>limite)failure('La señal no entregó imágenes dentro del tiempo de espera. Reintente o consulte Diagnóstico; la captura de comentarios continúa.',true);
        },500);
    }
    function start(url,converted=false){
        if(!url||url===source)return;
        closeVideo();source=url;adapted=converted;lastError='';phase('loading','Conectando la transmisión…');buttons();vigilar();
        if(window.Hls?.isSupported()){
            const engine=new Hls({enableWorker:false,maxBufferLength:15,backBufferLength:12,manifestLoadingTimeOut:10000,levelLoadingTimeOut:10000,fragLoadingTimeOut:15000,manifestLoadingMaxRetry:1,levelLoadingMaxRetry:1,fragLoadingMaxRetry:1});hls=engine;
            engine.on(Hls.Events.MANIFEST_PARSED,()=>{if(hls!==engine)return;video.play().catch(()=>{phase('paused','Pulse Play en los controles para comenzar.');buttons();});});
            engine.on(Hls.Events.ERROR,(_,d)=>{
                if(hls!==engine||!d.fatal)return;const status=d.response?.code||d.networkDetails?.status;
                if([401,403].includes(status)){failure('La sesión no permite consultar esta señal. Vuelva a iniciar sesión.',false,false);return;}
                if(status===410){failure('El LIVE terminó o la captura está pausada. La vista se actualizará al detectar otra sala.',false,false);return;}
                if(d.type===Hls.ErrorTypes.MEDIA_ERROR&&!recovered){recovered=true;engine.recoverMediaError();return;}
                failure('No se pudo reproducir la señal pública. Reintente o consulte Diagnóstico.',d.type===Hls.ErrorTypes.NETWORK_ERROR);
            });engine.attachMedia(video);engine.loadSource(url);
        }else if(video.canPlayType('application/vnd.apple.mpegurl')){video.src=url;video.play().catch(()=>{phase('paused','Pulse Play en los controles para comenzar.');buttons();});}
        else failure('Este navegador no admite HLS. Abra el LIVE en TikTok.',false,false);
    }
    async function preparar(){
        close();adapted=true;preparing=true;phase('loading','Preparando automáticamente la transmisión de esta sala…');buttons();
        const seq=++generation,started=Date.now();
        try{
            const nuevo=await post(info.preparar_url);
            if(seq!==generation||!intent){if(nuevo.detener_url)post(nuevo.detener_url).catch(()=>{});return;}
            adapter=nuevo;
            async function poll(){
                if(seq!==generation||!intent||!adapter)return;
                try{
                    const r=await fetch(adapter.estado_url,{headers:{Accept:'application/json'},cache:'no-store',signal:AbortSignal.timeout(8000)});
                    if(seq!==generation)return;if(r.redirected||!r.ok)throw Error('La preparación caducó o la sala dejó de estar activa.');
                    const d=await r.json();if(seq!==generation)return;
                    root.dataset.adaptadorEstado=d.estado||'';root.dataset.adaptadorCodigo=d.codigo||'';
                    if(d.estado==='error')throw Error(d.mensaje||'El adaptador no pudo leer la señal entregada por TikTok.');
                    if(d.disponible&&!source){preparing=false;start(adapter.manifest_url,true);}
                    if(!source){phase('loading',d.mensaje||'Esperando la preparación de la transmisión…');if(Date.now()-started>25000)throw Error('La transmisión no estuvo lista en 25 segundos. Revise el capturador y FFmpeg en Diagnóstico.');}
                    if(d.estado!=='finalizado'&&seq===generation)adapterTimer=setTimeout(poll,1500);
                }catch(e){if(seq===generation)failure(e.message,false,false);}
            }await poll();
        }catch(e){if(seq===generation)failure(e.message||'No se pudo adaptar esta transmisión.',false,false);}
    }
    function iniciar(){if(info.url){adapted=false;start(info.url);}else if(info.preparar_url){fallbackUsed=true;preparar();}else failure('TikTok no entregó una fuente de video para esta sala.',false,false);}
    function update(d){
        const changed=info.url!==d?.url||info.preparar_url!==d?.preparar_url;info=d||{};
        if(changed){lastError='';failures=0;recovered=false;fallbackUsed=false;if(intent){close();}}
        if(!info.disponible){if(source||preparing||adapter)close();phase('waiting',info.mensaje||'Esperando una señal pública compatible.');}
        else if(intent&&!retryTimer&&!preparing&&!adapter)iniciar();
        else if(!intent&&!lastError)phase('idle',info.mensaje||'Señal pública disponible. Pulse Reproducir LIVE.');buttons();
    }
    play.addEventListener('click',()=>{intent=true;failures=0;recovered=false;lastError='';fallbackUsed=false;close();iniciar();});
    stop?.addEventListener('click',()=>{intent=false;lastError='';close();phase('idle','Vista detenida. El monitoreo y los comentarios continúan.');buttons();});
    video.addEventListener('playing',()=>{if(!intent||!source)return;lastProgress=performance.now();if(video.videoWidth>0){phase('playing','Transmisión en reproducción. Puede activar el sonido.');buttons();}});
    video.addEventListener('waiting',()=>{if(intent&&source){phase('loading','Cargando la señal…');buttons();}});
    video.addEventListener('pause',()=>{if(intent&&source&&!video.ended){phase('paused','Reproducción en pausa. La captura de comentarios continúa.');buttons();}});
    video.addEventListener('ended',()=>{if(intent)failure('La señal terminó. Espere a la próxima sala o abra el LIVE en TikTok.',false,false);});
    video.addEventListener('error',()=>{if(intent&&!hls&&source)failure('El navegador no pudo reproducir esta señal.');});
    root.querySelector('[data-tt-probe]')?.addEventListener('click',async()=>{
        if(!info.diagnostico)return;probing=true;buttons();message.textContent='Comprobando la señal de esta sala…';
        try{const d=await post(info.diagnostico);message.textContent=d.mensaje;root.dataset.diagnosticoResultado=d.codigo;}
        catch{message.textContent='No se pudo completar la prueba. Revise su sesión y la conexión del VPS.';}finally{probing=false;buttons();}
    });
    window.addEventListener('tiktok:video',e=>update(e.detail));
    update({disponible:root.dataset.disponible==='1',url:root.dataset.url||null,preparar_url:root.dataset.preparar||null,diagnostico:root.dataset.diagnostico,mensaje:message.textContent});
    window.addEventListener('pagehide',()=>{intent=false;close();});
})();
