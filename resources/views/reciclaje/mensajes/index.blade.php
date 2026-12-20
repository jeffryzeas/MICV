<x-reciclaje.pagina titulo="Mensajes / SMS" activo="rec-mensajes">
    <x-slot name="header">
        <div class="flex items-center gap-2"><i data-lucide="send" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Mensajes para WhatsApp</h2></div>
        <p class="text-gray-500 text-sm mt-1">Todos los mensajes acá mismo. Editá si hace falta y enviá por WhatsApp. No hay que salir a otro módulo.</p>
    </x-slot>

    <div class="max-w-4xl mx-auto space-y-6">
        {{-- Fecha / responsable --}}
        <div class="bg-white rounded-xl shadow p-4">
            <form method="GET" class="flex flex-wrap items-end gap-3">
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ $fecha->format('Y-m-d') }}" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Responsable (pichingas)</label>
                    <select name="responsable" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="">Todos</option>@foreach ($responsables as $r)<option value="{{ $r }}" @selected(request('responsable')===$r)>{{ $r }}</option>@endforeach</select>
                </div>
                <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="refresh-cw" class="size-4"></i> Actualizar</button>
            </form>
        </div>

        {{-- Envío por la API de WhatsApp --}}
        <div class="flex flex-wrap items-center gap-3 rounded-xl border px-4 py-3 text-sm {{ $destinos ? 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200' : 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200' }}">
            <i data-lucide="{{ $destinos ? 'message-circle' : 'triangle-alert' }}" class="size-5 shrink-0"></i>
            @if($destinos)
                <div class="flex-1"><b>Enviar por API:</b> cada mensaje sale tal cual desde el WhatsApp del sistema.
                    @unless($waListo)<span class="block text-xs opacity-80">{{ $waMotivo }} Sin la plantilla solo llega a quien haya escrito al WhatsApp del sistema en las últimas 24 h.</span>@endunless</div>
                <label class="flex items-center gap-2 text-xs font-medium">Para
                    <select id="reiApiDestino" class="rounded-lg border-gray-300 text-sm">
                        @if(count($destinos) > 1)<option value="">Todos ({{ count($destinos) }})</option>@endif
                        @foreach($destinos as $i => $x)<option value="{{ $i }}">{{ ($x['nombre'] ?? '') ?: 'Jefe' }} · {{ $x['telefono'] }}</option>@endforeach
                    </select></label>
            @else
                <div class="flex-1"><b>Enviar por API:</b> primero agregue los números del jefe en «Reporte diario por WhatsApp».</div>
                @if(\App\Support\Reciclaje::puede('rec_avisos'))<a href="{{ route('reciclaje.avisos.index') }}" class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700"><i data-lucide="settings-2" class="size-4"></i> Configurar números</a>@endif
            @endif
        </div>

        {{-- Resumen del día --}}
        <div class="bg-white rounded-xl shadow p-6">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="clipboard-list" class="size-4"></i> Resumen del día</h3>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" onclick="reiCopiar('resumen')" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="copy" class="size-4"></i> Copiar</button>
                    @if($destinos)<button type="button" onclick="reiApi('resumen', this)" class="inline-flex items-center gap-2 bg-azul-800 hover:bg-azul-950 text-white text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="send-horizontal" class="size-4"></i> Enviar por API</button>@endif
                    <a id="waresumen" href="#" target="_blank" class="inline-flex items-center gap-2 bg-emerald-500 hover:bg-emerald-600 text-white text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="send" class="size-4"></i> WhatsApp</a>
                </div>
            </div>
            <textarea id="resumen" oninput="reiAct('resumen','waresumen')" class="w-full h-72 font-mono text-sm text-gray-700 bg-gray-50 border border-gray-200 rounded-lg p-3">{{ $smsResumen }}</textarea>
        </div>

        {{-- Pichingas --}}
        <div class="bg-white rounded-xl shadow p-6">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="washing-machine" class="size-4"></i> Pichingas lavadas</h3>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" onclick="reiCopiar('pichingas')" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="copy" class="size-4"></i> Copiar</button>
                    @if($destinos)<button type="button" onclick="reiApi('pichingas', this)" class="inline-flex items-center gap-2 bg-azul-800 hover:bg-azul-950 text-white text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="send-horizontal" class="size-4"></i> Enviar por API</button>@endif
                    <a id="wapichingas" href="#" target="_blank" class="inline-flex items-center gap-2 bg-emerald-500 hover:bg-emerald-600 text-white text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="send" class="size-4"></i> WhatsApp</a>
                </div>
            </div>
            <textarea id="pichingas" oninput="reiAct('pichingas','wapichingas')" class="w-full h-64 font-mono text-sm text-gray-700 bg-gray-50 border border-gray-200 rounded-lg p-3">{{ $smsPichingas }}</textarea>
        </div>

        {{-- Solventes --}}
        <div>
            <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 mb-3"><i data-lucide="fuel" class="size-4"></i> Consumo de solventes</h3>
            <div class="space-y-3">
            @forelse ($solventes as $s)
                <div class="bg-white rounded-xl shadow p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div class="flex items-center gap-2"><span class="font-semibold text-azul-950">{{ $s->nombre }}</span><span class="text-xs text-gray-400">· disponible {{ rtrim(rtrim(number_format($s->disponible(),2),'0'),'.') }} gal</span></div>
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="reiCopiar('sv{{ $s->id }}')" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="copy" class="size-4"></i> Copiar</button>
                            @if($destinos)<button type="button" onclick="reiApi('sv{{ $s->id }}', this)" class="inline-flex items-center gap-2 bg-azul-800 hover:bg-azul-950 text-white text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="send-horizontal" class="size-4"></i> Enviar por API</button>@endif
                            <a id="wasv{{ $s->id }}" href="#" target="_blank" class="inline-flex items-center gap-2 bg-emerald-500 hover:bg-emerald-600 text-white text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="send" class="size-4"></i> WhatsApp</a>
                        </div>
                    </div>
                    <textarea id="sv{{ $s->id }}" oninput="reiAct('sv{{ $s->id }}','wasv{{ $s->id }}')" class="w-full h-48 font-mono text-sm text-gray-700 bg-gray-50 border border-gray-200 rounded-lg p-3">{{ $s->textoSms() }}</textarea>
                </div>
            @empty
                <div class="bg-white rounded-xl shadow p-8 text-center text-gray-400">No hay solventes activos.</div>
            @endforelse
            </div>
        </div>
    </div>

    <script>
        function reiAct(txtId, waId){
            var t = document.getElementById(txtId).value;
            document.getElementById(waId).href = 'https://wa.me/?text=' + encodeURIComponent(t);
        }
        function reiApi(txtId, b){
            var sel = document.getElementById('reiApiDestino');
            var para = sel ? sel.options[sel.selectedIndex].text : '';
            Swal.fire({ icon:'question', title:'¿Enviar por WhatsApp?', text:'Para: ' + para, showCancelButton:true, confirmButtonText:'Sí, enviar', cancelButtonText:'Cancelar' }).then(function(r){
                if (!r.isConfirmed) return;
                b.disabled = true;
                fetch(@json(route('reciclaje.mensajes.whatsapp')), { method:'POST', headers:{ 'Content-Type':'application/json', 'Accept':'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ texto: document.getElementById(txtId).value, fecha: @json($fecha->format('Y-m-d')), destino: sel && sel.value !== '' ? Number(sel.value) : null }) })
                    .then(function(res){ return res.json().then(function(j){ return [res.ok, j]; }); })
                    .then(function(x){ Swal.fire({ icon: x[0] && x[1].ok ? 'success' : 'error', title: x[0] && x[1].ok ? 'Enviado' : 'No se pudo enviar', text: x[1].mensaje || x[1].message || '' }); })
                    .catch(function(){ Swal.fire({ icon:'error', title:'No se pudo enviar', text:'Revise la conexión e intente de nuevo.' }); })
                    .finally(function(){ b.disabled = false; });
            });
        }
        function reiCopiar(txtId){
            navigator.clipboard.writeText(document.getElementById(txtId).value).then(function(){
                Swal.fire({ icon:'success', title:'Copiado', timer:1000, showConfirmButton:false });
            });
        }
        // inicializar todos los enlaces de WhatsApp
        document.querySelectorAll('textarea[id]').forEach(function(t){
            var wa = document.getElementById('wa' + t.id);
            if (wa) wa.href = 'https://wa.me/?text=' + encodeURIComponent(t.value);
        });
    </script>
</x-reciclaje.pagina>
