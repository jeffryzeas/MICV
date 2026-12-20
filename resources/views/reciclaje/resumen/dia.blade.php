<x-reciclaje.pagina titulo="Resumen del día" activo="rec-resumen">
    <x-slot name="header">
        <div class="flex items-center gap-2"><i data-lucide="clipboard-list" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Resumen del día (mensaje maestro)</h2></div>
        <p class="text-gray-500 text-sm mt-1">Junta pintura, thinner y estañones lavados del día y arma el mensaje para el patrón.</p>
    </x-slot>

    <div class="max-w-3xl mx-auto space-y-6">
        <div class="bg-white rounded-xl shadow p-6">
            <form method="GET" class="flex items-end gap-3">
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ $fecha->format('Y-m-d') }}" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="refresh-cw" class="size-4"></i> Ver</button>
            </form>
        </div>

        <div class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between mb-3">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="message-circle" class="size-4"></i> Mensaje del día</h3>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="reiCopiar()" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="copy" class="size-4"></i> Copiar</button>
                    <a id="reiWa" href="#" target="_blank" class="inline-flex items-center gap-2 bg-emerald-500 hover:bg-emerald-600 text-white text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="send" class="size-4"></i> WhatsApp</a>
                </div>
            </div>
            <p class="text-xs text-gray-400 mb-2">Podés editar el texto antes de enviarlo.</p>
            <textarea id="reiSms" oninput="reiActualizar()" class="w-full h-72 font-mono text-sm text-gray-700 bg-gray-50 border border-gray-200 rounded-lg p-3">{{ $sms }}</textarea>
        </div>
    </div>

    <script>
        function reiActualizar(){
            var t = document.getElementById('reiSms').value;
            document.getElementById('reiWa').href = 'https://wa.me/?text=' + encodeURIComponent(t);
        }
        function reiCopiar(){
            navigator.clipboard.writeText(document.getElementById('reiSms').value).then(function(){
                Swal.fire({ icon:'success', title:'Copiado', timer:1000, showConfirmButton:false });
            });
        }
        reiActualizar();
    </script>
</x-reciclaje.pagina>
