@php($porTelegram=($p->canal??'correo')==='telegram')
@php($porWhatsapp=($p->canal??'correo')==='whatsapp')
<x-publico :titulo="$porTelegram?'Verificar Telegram':($porWhatsapp?'Verificar WhatsApp':'Verificar correo')">
    <div class="text-center mb-5">
        @if($porWhatsapp)<span class="mx-auto mb-2 grid size-12 place-items-center rounded-full bg-emerald-50 text-emerald-600"><x-icono name="message-circle" class="size-6"/></span>@endif
        <h2 class="font-bold text-lg text-[#061a33]">{{ $porTelegram?'Verifique su número de Telegram':($porWhatsapp?'Verifique su número de WhatsApp':'Verifique su correo') }}</h2>
        <p class="text-sm text-gray-500 mt-1">Escriba el código de 6 dígitos que enviamos a<br><b class="text-gray-700">{{ $porTelegram?$p->datos['telefono_telegram']:($porWhatsapp?\App\Services\WhatsApp\Acceso::bonito(ltrim($p->datos['telefono_whatsapp'],'+')):$p->email) }}</b></p>
    </div>

    @if(session('aviso_correo'))
        <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
            No se pudo enviar el código todavía. {{ session('aviso_correo') }}
            @if(session('codigo_debug'))<div class="mt-2">Modo de prueba (APP_DEBUG): su código es <b class="font-mono text-base">{{ session('codigo_debug') }}</b></div>@endif
        </div>
    @endif

    @if($porTelegram)<div id="registro-entrega" data-url="{{ route('registro.codigo.estado') }}" class="text-sm text-gray-500 mb-4" role="status" aria-live="polite">{{ $p->entrega_error ?? ['en_cola'=>'Esperando al trabajador de Telegram…','enviando'=>'Enviando el código…','enviado'=>'Código enviado por Telegram.'][$p->entrega_estado] ?? 'Preparando el código…' }}</div>@endif
    <form method="POST" action="{{ route('registro.codigo.guardar') }}" class="space-y-4">
        @csrf
        <input type="text" name="codigo" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required autofocus placeholder="000000" pattern="\d{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6);"
               class="w-full text-center tracking-[0.6em] font-mono text-2xl border-2 border-gray-300 rounded-xl px-3 py-3 focus:outline-none focus:border-[#0B3C74]">
        <button type="submit" class="w-full text-white font-semibold uppercase text-sm tracking-wide py-3 rounded-lg" style="background-color:#0B3C74;" data-cargando="Verificando…">Verificar y crear mi cuenta</button>
    </form>

    <div class="flex items-center justify-between mt-5 text-sm">
        <form method="POST" action="{{ route('registro.codigo.reenviar') }}">@csrf
            <button type="submit" id="btnReenviar" class="font-semibold text-[#0B3C74] underline disabled:text-gray-400 disabled:no-underline" @disabled($espera > 0)>
                Enviar otro código <span id="cuenta">{{ $espera > 0 ? "($espera s)" : '' }}</span>
            </button>
        </form>
        <form method="POST" action="{{ route('registro.codigo.cancelar') }}">@csrf<button class="text-gray-500 hover:text-red-600">Cambiar mis datos</button></form>
    </div>
    <p class="text-[11px] text-gray-400 mt-4 text-center">Su cuenta se crea cuando confirme el código. Vence en 15 minutos. {{ $porTelegram?'Revise la conversación de Telegram enviada por Mi CV.':($porWhatsapp?'Revise sus chats de WhatsApp: en el mensaje puede tocar «Copiar código».':'Revise también la carpeta de spam o Promociones.') }}</p>
    <script>
    (()=>{const p=document.getElementById('registro-entrega');if(!p)return;let ocupado=false,fin=false;async function estado(){if(ocupado||fin||document.hidden)return;ocupado=true;try{const r=await fetch(p.dataset.url,{headers:{Accept:'application/json'},cache:'no-store'});if(r.redirected||!r.ok){fin=true;return;}const d=await r.json();p.textContent=d.detalle||({en_cola:'Esperando al trabajador de Telegram…',enviando:'Enviando el código…',enviado:'Código enviado por Telegram.'}[d.estado]||'');fin=d.vencido||['enviado','error','incierto'].includes(d.estado);}catch{}finally{ocupado=false;}}const t=setInterval(()=>fin?clearInterval(t):estado(),3000);estado();})();
    </script><script>
    (function(){ let s = {{ (int) $espera }}; const b = document.getElementById('btnReenviar'), c = document.getElementById('cuenta');
      if (s <= 0) return; const t = setInterval(function(){ s--; c.textContent = s > 0 ? '(' + s + ' s)' : ''; if (s <= 0) { b.disabled = false; clearInterval(t); } }, 1000); })();
    </script>
</x-publico>
