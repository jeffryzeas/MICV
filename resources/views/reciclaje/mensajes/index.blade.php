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

        {{-- Resumen del día --}}
        <div class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between mb-3">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="clipboard-list" class="size-4"></i> Resumen del día</h3>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="reiCopiar('resumen')" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="copy" class="size-4"></i> Copiar</button>
                    <a id="waresumen" href="#" target="_blank" class="inline-flex items-center gap-2 bg-emerald-500 hover:bg-emerald-600 text-white text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="send" class="size-4"></i> WhatsApp</a>
                </div>
            </div>
            <textarea id="resumen" oninput="reiAct('resumen','waresumen')" class="w-full h-72 font-mono text-sm text-gray-700 bg-gray-50 border border-gray-200 rounded-lg p-3">{{ $smsResumen }}</textarea>
        </div>

        {{-- Pichingas --}}
        <div class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between mb-3">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="washing-machine" class="size-4"></i> Pichingas lavadas</h3>
                <div class="flex items-center gap-2">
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
                    <div class="flex items-center justify-between mb-3">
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
