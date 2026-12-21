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

        {{-- Envío por la API de WhatsApp: marcar qué mensajes y a quién --}}
        <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4 text-sm dark:border-emerald-800 dark:bg-emerald-950/30">
            <div class="mb-3 flex items-center gap-2 font-bold text-emerald-900 dark:text-emerald-200"><i data-lucide="message-circle" class="size-5"></i> Enviar por WhatsApp (API)</div>
            <div class="grid gap-4 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_auto] lg:items-end">
                <div>
                    <p class="mb-1.5 text-xs font-medium text-gray-600">¿Qué mensajes? (salen tal cual están abajo)</p>
                    <div class="flex flex-wrap gap-2">
                        <label class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-1.5 dark:border-gray-700 dark:bg-gray-800"><input type="checkbox" class="rei-api" value="resumen" checked> Resumen del día</label>
                        <label class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-1.5 dark:border-gray-700 dark:bg-gray-800"><input type="checkbox" class="rei-api" value="pichingas"> Pichingas</label>
                        @foreach($solventes as $s)
                            <label class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-1.5 dark:border-gray-700 dark:bg-gray-800"><input type="checkbox" class="rei-api" value="sv{{ $s->id }}"> Solvente: {{ $s->nombre }}</label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <label for="reiApiPara" class="mb-1.5 block text-xs font-medium text-gray-600">¿A quién?</label>
                    <select id="reiApiPara" class="w-full rounded-lg border-gray-300 text-sm" onchange="document.getElementById('reiApiOtro').classList.toggle('hidden', this.value !== 'otro')">
                        @foreach($destinos as $x)<option value="p:{{ $x['personal_id'] }}">{{ $x['jefe'] ? 'Jefe · ' : '' }}{{ $x['nombre'] }} · {{ $x['telefono'] }}</option>@endforeach
                        <option value="otro" @selected(!$destinos)>Otro número…</option>
                    </select>
                    <input id="reiApiOtro" type="tel" inputmode="tel" maxlength="30" placeholder="+506 8888 8888" class="mt-2 w-full rounded-lg border-gray-300 text-sm {{ $destinos ? 'hidden' : '' }}">
                    @unless($destinos)<p class="mt-1 text-[11px] text-gray-500">Ponga el teléfono del jefe en «Personal y firmantes» y aparecerá aquí.</p>@endunless
                </div>
                <button type="button" onclick="reiApi(this)" class="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-600 px-5 py-2.5 font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"><i data-lucide="send" class="size-4"></i> Enviar</button>
            </div>
            @unless($waListo)<p class="mt-3 text-xs text-amber-800 dark:text-amber-300"><i data-lucide="triangle-alert" class="mr-1 inline size-3.5"></i>{{ $waMotivo }} Sin esa plantilla solo le llega a quien haya escrito al WhatsApp del sistema en las últimas 24 h.</p>@endunless
        </div>

        {{-- Resumen del día --}}
        <div class="bg-white rounded-xl shadow p-6">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="clipboard-list" class="size-4"></i> Resumen del día</h3>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" onclick="reiCopiar('resumen')" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="copy" class="size-4"></i> Copiar</button>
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
        function reiApi(b){
            var marcados = [].slice.call(document.querySelectorAll('.rei-api:checked'));
            if (!marcados.length) { Swal.fire({ icon:'info', title:'Marque al menos un mensaje' }); return; }
            var sel = document.getElementById('reiApiPara'), otro = document.getElementById('reiApiOtro');
            if (sel.value === 'otro' && !otro.value.trim()) { otro.focus(); return; }
            var para = sel.value === 'otro' ? otro.value.trim() : sel.options[sel.selectedIndex].text;
            var nombres = marcados.map(function (c) { return c.parentNode.textContent.trim(); });
            Swal.fire({ icon:'question', title:'¿Enviar por WhatsApp?', html: '<b>Para:</b> ' + para.replace(/</g,'&lt;') + '<br><b>Mensajes:</b> ' + nombres.join(', ').replace(/</g,'&lt;'), showCancelButton:true, confirmButtonText:'Sí, enviar', cancelButtonText:'Cancelar' }).then(function(r){
                if (!r.isConfirmed) return;
                b.disabled = true;
                fetch(@json(route('reciclaje.mensajes.whatsapp')), { method:'POST', headers:{ 'Content-Type':'application/json', 'Accept':'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ textos: marcados.map(function (c) { return document.getElementById(c.value).value; }), para: sel.value, telefono: otro.value, fecha: @json($fecha->format('Y-m-d')) }) })
                    .then(function(res){ return res.json().then(function(j){ return [res.ok, j]; }); })
                    .then(function(x){ var err = x[1].errors ? Object.values(x[1].errors)[0][0] : ''; Swal.fire({ icon: x[0] && x[1].ok ? 'success' : 'error', title: x[0] && x[1].ok ? 'Enviado' : 'No se pudo enviar', text: err || x[1].mensaje || x[1].message || '' }); })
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
