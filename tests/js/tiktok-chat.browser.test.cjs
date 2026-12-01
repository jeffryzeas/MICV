'use strict';
const {test,before,after}=require('node:test');
const assert=require('node:assert/strict');
const path=require('node:path');
const puppeteer=require('puppeteer');
let browser;
before(async()=>{browser=await puppeteer.launch({executablePath:process.env.MICV_CHROME_PATH||undefined,args:['--no-sandbox','--disable-dev-shm-usage']});});
after(async()=>{await browser?.close();});
const root=path.resolve(__dirname,'../..');
function html(){return `<meta name="csrf-token" content="fixture"><div id="tt-cuenta" data-url="http://chat.test/eventos" data-cursor="0">
<div class="tt-health"><span data-tt-salud></span><span data-tt-salud-ayuda></span></div>
<div id="tt-comentarios-body"><div id="tt-vacio">Esperando comentarios</div></div><table><tbody id="tt-lives-body"></tbody></table>
${['tt-total','tt-lives-total','tt-actualizacion','tt-detalle','tt-estado','tt-monitoreo','tt-reintento','tt-nuevos-aviso','tt-procedencia-live'].map(id=>'<p id="'+id+'"></p>').join('')}
<form data-tt-toggle><input name="monitorear"><button><span></span></button></form><form id="tt-export-live-actual"><button><span></span></button></form></div>`;}
async function pagina(data){
 const p=await browser.newPage();const errors=[];p.on('pageerror',e=>errors.push(e.message));await p.setRequestInterception(true);
 p.on('request',r=>r.url().includes('/eventos')?r.respond({status:200,contentType:'application/json',body:JSON.stringify(data),headers:{'Access-Control-Allow-Origin':'*'}}):r.respond({status:200,contentType:'text/html',body:html()}));
 await p.goto('http://chat.test/');await p.addScriptTag({path:path.join(root,'public/js/tiktok.js')});await p.waitForFunction(()=>document.getElementById('tt-actualizacion').textContent.startsWith('Actualizado'));
 return {p,errors};
}
const estado=(extra={})=>({comentarios:[],cursor:0,total:0,lives:[],lives_total:0,fuentes:[],perfil:null,fotos:[],monitorear:true,estado:'error',etiqueta:'Conexión pendiente',detalle:'',reintento:null,salud:{activo:true,simultaneos:3},...extra});
test('servicio activo no se presenta como chat conectado si la sala no se resolvió',async()=>{
 const {p,errors}=await pagina(estado());try{assert.match(await p.$eval('[data-tt-salud-ayuda]',e=>e.textContent),/chat pendiente de conexión/);assert.match(await p.$eval('#tt-detalle',e=>e.textContent),/todavía no se confirmó/);assert.deepEqual(errors,[]);}finally{await p.close();}
});
test('comentario recibido se muestra aunque la señal de video no esté disponible',async()=>{
 const {p,errors}=await pagina(estado({estado:'en_live',etiqueta:'En directo',sala_actual:'7777777777777777777',fuente_actual:'invitado',anfitrion_actual:null,comentarios_live_actual:1,total:1,cursor:9,video:{disponible:false,url:null},comentarios:[{id:9,ms:1730000000000,autor:'persona_privada',nombre:'Persona',texto:'Comentario público sin video',fecha:'10:30 AM',utc:'UTC',origen:'live_publico',foto_estado:'no_recibida'}]}));
 try{assert.match(await p.$eval('#tt-comentarios-body',e=>e.textContent),/Comentario público sin video/);assert.match(await p.$eval('#tt-detalle',e=>e.textContent),/no necesita video/);assert.match(await p.$eval('#tt-procedencia-live',e=>e.textContent),/Anfitrión no identificado/);assert.match(await p.$eval('[data-tt-salud-ayuda]',e=>e.textContent),/Chat conectado/);assert.deepEqual(errors,[]);}finally{await p.close();}
});
