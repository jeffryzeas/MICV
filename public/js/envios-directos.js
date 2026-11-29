(() => {
 'use strict';
 const pendientes=new WeakSet();
 document.addEventListener('submit',async e=>{
  const f=e.target;if(!(f instanceof HTMLFormElement)||!f.hasAttribute('data-envio-directo'))return;
  e.preventDefault();e.stopImmediatePropagation();if(pendientes.has(f))return;
  if(!f.checkValidity()){f.reportValidity();return;}pendientes.add(f);
  const b=e.submitter,original=b?.innerHTML;let enviado=false;
  if(b){b.disabled=true;b.textContent='Comprobando destinatario…';}
  let error=f.querySelector('[data-envio-error]');if(!error){error=document.createElement('p');error.dataset.envioError='';error.setAttribute('role','alert');error.className='text-sm text-red-700 mt-4';f.append(error);}error.textContent='';
  try{
   const r=await fetch(f.dataset.envioDirecto,{method:'POST',body:new FormData(f),headers:{Accept:'application/json'},credentials:'same-origin',signal:AbortSignal.timeout(90000)});
   if(r.redirected||[401,403,419].includes(r.status))throw Error('La sesión venció o no tiene acceso. Recargue la página para continuar.');
   const d=await r.json();if(!r.ok)throw Error(Object.values(d.errors||{}).flat()[0]||d.message||'No se pudo confirmar el destinatario.');
   const aviso={title:d.titulo||'¿Confirmar y enviar?',text:d.resumen,icon:'question',showCancelButton:true,focusCancel:true,confirmButtonText:'Sí, enviar',cancelButtonText:'Cancelar'};
   const ok=window.jzAlerta?await window.jzAlerta(aviso):{isConfirmed:window.confirm(aviso.title+'\n\n'+aviso.text)};
   if(!ok.isConfirmed)return;
   let token=f.querySelector('[name=confirmacion_envio]');if(!token){token=document.createElement('input');token.type='hidden';token.name='confirmacion_envio';f.append(token);}token.value=d.confirmacion;
   enviado=true;if(b)b.textContent='Enviando…';
   f.dispatchEvent(new CustomEvent('jz:envio-confirmado'));
   HTMLFormElement.prototype.submit.call(f);
  }catch(ex){error.textContent=ex.message||'No se pudo completar la operación. Intente de nuevo.';error.scrollIntoView({block:'center'});}
  finally{if(!enviado){pendientes.delete(f);if(b){b.disabled=false;b.innerHTML=original;}}}
 },true);
})();
