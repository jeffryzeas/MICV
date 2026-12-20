<x-reciclaje.pagina titulo="Solvente" activo="rec-solventes">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <i data-lucide="fuel" class="size-5 text-azul-800"></i>
                <h2 class="text-xl font-bold text-azul-950">{{ $solvente->nombre }}</h2>
                @if($solvente->codigo)<span class="font-mono text-xs text-gray-400">· {{ $solvente->codigo }}</span>@endif
                <span class="px-3 py-1 rounded-full text-xs font-bold {{ $solvente->estado === 'finalizado' ? 'bg-gray-200 text-gray-600' : 'bg-emerald-100 text-emerald-700' }}">{{ strtoupper($solvente->estado) }}</span>
                @if($solvente->estado === 'finalizado' && $solvente->disponible() > 0.001)<span class="px-3 py-1 rounded-full text-xs font-bold {{ $solvente->saldo_tipo === 'sobrante' ? 'bg-azul-50 text-azul-800' : 'bg-amber-100 text-amber-700' }}">{{ $solvente->saldo_tipo === 'sobrante' ? 'SOBRANTE' : 'FALTANTE' }} {{ rtrim(rtrim(number_format($solvente->disponible(),2),'0'),'.') }} GAL</span>@endif
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('reciclaje.solventes.edit', $solvente) }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="pencil" class="size-4"></i> Editar</a>
                @if($solvente->estado === 'finalizado')
                    <form action="{{ route('reciclaje.solventes.finalizar', $solvente) }}" method="POST" data-confirm="¿Reabrir este estañón?">@csrf<button class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="rotate-ccw" class="size-4"></i> Reabrir</button></form>
                @else
                    <div class="relative" x-data="{ abrir: false }">
                        <button type="button" @click="abrir = !abrir" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="flag" class="size-4"></i> Finalizar</button>
                        <div x-show="abrir" x-cloak @click.outside="abrir=false" class="absolute right-0 mt-2 w-72 bg-white rounded-xl shadow-lg ring-1 ring-gray-200 p-4 z-20">
                            <form action="{{ route('reciclaje.solventes.finalizar', $solvente) }}" method="POST" class="space-y-3">
                                @csrf
                                <div class="text-sm font-bold text-azul-950">Finalizar estañón</div>
                                @if($solvente->disponible() > 0.001)
                                    <div class="text-xs text-gray-500">Quedan <strong>{{ rtrim(rtrim(number_format($solvente->disponible(),2),'0'),'.') }} gal</strong> en el sistema. ¿Ese saldo es…?</div>
                                    <label class="flex items-center gap-2 text-sm"><input type="radio" name="saldo_tipo" value="faltante" checked class="text-azul-600"> Faltante <span class="text-xs text-gray-400">(lo normal)</span></label>
                                    <label class="flex items-center gap-2 text-sm"><input type="radio" name="saldo_tipo" value="sobrante" class="text-azul-600"> Sobrante</label>
                                @else
                                    <div class="text-xs text-gray-500">Se consumió completo, sin saldo.</div>
                                @endif
                                <button class="w-full inline-flex items-center justify-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="flag" class="size-4"></i> Confirmar</button>
                            </form>
                        </div>
                    </div>
                @endif
                <a href="{{ route('reciclaje.solventes.index') }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm px-3 py-2 rounded-lg"><i data-lucide="arrow-left" class="size-4"></i> Volver</a>
            </div>
        </div>
    </x-slot>

    <div class="max-w-5xl mx-auto" x-data="{ tab: '{{ $solvente->estado === 'finalizado' && request('tab') === 'registrar' ? 'resumen' : request('tab', 'resumen') }}', usoVario: false }">
        <div class="flex flex-wrap gap-1 bg-white rounded-xl shadow p-1 mb-6">
            <button @click="tab='resumen'" :class="tab==='resumen' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="gauge" class="size-4"></i> Resumen</button>
            @if($solvente->estado === 'activo')<button @click="tab='registrar'" :class="tab==='registrar' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="minus-circle" class="size-4"></i> Registrar retiro</button>@endif
            <button @click="tab='historial'" :class="tab==='historial' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="history" class="size-4"></i> Historial</button>
            <button @click="tab='mensaje'" :class="tab==='mensaje' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="message-circle" class="size-4"></i> Mensaje</button>
        </div>

        <div x-show="tab==='resumen'" x-cloak class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl bg-azul-800/10 flex items-center justify-center shrink-0"><i data-lucide="fuel" class="size-5 text-azul-800"></i></div><div><div class="text-xs text-gray-500">Total</div><div class="text-xl font-bold text-azul-950">{{ rtrim(rtrim(number_format($solvente->galones_total,2),'0'),'.') }} gal</div></div></div>
            <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl bg-amber-500/15 flex items-center justify-center shrink-0"><i data-lucide="trending-down" class="size-5 text-amber-600"></i></div><div><div class="text-xs text-gray-500">Consumido</div><div class="text-xl font-bold text-amber-600">{{ rtrim(rtrim(number_format($solvente->consumido(),2),'0'),'.') }} gal</div></div></div>
            <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl {{ $solvente->disponible() <= 5 ? 'bg-red-500/15' : 'bg-emerald-500/15' }} flex items-center justify-center shrink-0"><i data-lucide="gauge" class="size-5 {{ $solvente->disponible() <= 5 ? 'text-red-600' : 'text-emerald-600' }}"></i></div><div><div class="text-xs text-gray-500">Disponible</div><div class="text-xl font-bold {{ $solvente->disponible() <= 5 ? 'text-red-600' : 'text-emerald-600' }}">{{ rtrim(rtrim(number_format($solvente->disponible(),2),'0'),'.') }} gal</div></div></div>
            <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl bg-azul-800/10 flex items-center justify-center shrink-0"><i data-lucide="droplets" class="size-5 text-azul-800"></i></div><div><div class="text-xs text-gray-500">Estañones lavados</div><div class="text-xl font-bold text-azul-950">{{ $solvente->estanonesLavados() }}</div></div></div>
        </div>

        @if($solvente->estado === 'activo')
        <div x-show="tab==='registrar'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between gap-3 mb-4"><h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="minus-circle" class="size-4"></i> Registrar retiro del día</h3><span class="text-xs text-gray-500">Disponible: <strong>{{ rtrim(rtrim(number_format($solvente->disponible(),2),'0'),'.') }} gal</strong></span></div>
            <form action="{{ route('reciclaje.solventes.consumo', $solvente) }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid md:grid-cols-4 gap-3 items-end">
                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ old('fecha', now()->format('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Persona</label><select name="persona" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="">— Elegí —</option>@foreach ($personal as $per)<option value="{{ $per->nombre }}" @selected(old('persona')===$per->nombre)>{{ $per->nombre }}</option>@endforeach</select></div>
                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Galones</label><input type="number" min="0" step="0.01" name="galones" value="{{ old('galones') }}" required placeholder="0" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                    <label class="inline-flex items-center gap-2 pb-2"><input type="checkbox" name="uso_vario" value="1" x-model="usoVario" class="rounded text-azul-600 focus:ring-azul-600"><span class="text-sm text-gray-700">Uso vario</span></label>
                </div>
                @if($solvente->proposito === 'lavar')
                <div class="grid md:grid-cols-3 gap-3 items-end" x-show="!usoVario">
                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Estañones lavados</label><input type="number" min="0" name="estanones_lavados" value="{{ old('estanones_lavados') }}" placeholder="0" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Revisados (buenos)</label><input type="number" min="0" name="revisados" value="{{ old('revisados') }}" placeholder="0" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Pendientes de lavar</label><input type="number" min="0" name="pendientes" value="{{ old('pendientes') }}" placeholder="0" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                </div>
                @endif
                @if($solvente->proposito === 'lavar')
                <div class="bg-azul-50 border border-azul-100 rounded-lg px-4 py-3 text-xs text-gray-600 flex gap-2"><i data-lucide="info" class="size-4 text-azul-800 shrink-0"></i><span><strong>¿Lavó con solvente sobrante?</strong> Ponga <strong>0 galones</strong> y anote los estañones lavados: queda registrado el trabajo sin descontar solvente.</span></div>
                @endif
                <div class="flex justify-end"><button class="inline-flex items-center justify-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="plus" class="size-4"></i> Agregar retiro</button></div>
            </form>
        </div>
        @endif

        <div x-show="tab==='historial'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between flex-wrap gap-3 mb-4">
                <div><h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="history" class="size-4"></i> Historial de retiros</h3><p class="text-xs text-gray-400 mt-1">Por defecto se carga únicamente el mes actual.</p></div>
                <a href="{{ route('reciclaje.solventes.pdf', ['solvente'=>$solvente, 'desde'=>$desde, 'hasta'=>$hasta]) }}" target="_blank" class="inline-flex items-center gap-2 border border-red-200 text-red-700 hover:bg-red-50 text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="file-text" class="size-4"></i> PDF del período</a>
            </div>
            <form method="GET" class="grid sm:grid-cols-2 lg:grid-cols-6 gap-2 items-end mb-4 bg-gray-50 rounded-lg p-3">
                <input type="hidden" name="tab" value="historial">
                <div class="lg:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Desde</label><input type="date" name="desde" value="{{ $desde }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div class="lg:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Hasta</label><input type="date" name="hasta" value="{{ $hasta }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <button class="inline-flex items-center justify-center gap-1 bg-azul-800 hover:bg-oro-500 text-white text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="filter" class="size-3.5"></i> Filtrar</button>
                <a href="{{ route('reciclaje.solventes.show', ['solvente'=>$solvente, 'tab'=>'historial']) }}" class="inline-flex items-center justify-center gap-1 border border-gray-300 hover:bg-white text-gray-600 text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="calendar-days" class="size-3.5"></i> Mes actual</a>
            </form>
            <div class="flex justify-end mb-3"><span class="text-xs bg-azul-50 text-azul-800 px-3 py-1.5 rounded-full">Total del período: <strong>{{ rtrim(rtrim(number_format($totalPeriodo,2),'0'),'.') }} gal</strong></span></div>
            @php $esLavar = $solvente->proposito === 'lavar'; $volver = request()->fullUrlWithQuery(['tab' => 'historial']); @endphp
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Fecha</th><th class="py-2 pr-3">Persona</th><th class="py-2 pr-3 text-center">Galones</th>@if($esLavar)<th class="py-2 pr-3 text-center">Lavados</th><th class="py-2 pr-3 text-center">Revisados</th><th class="py-2 pr-3 text-center">Pendientes</th>@endif<th class="py-2 pr-3">Nota</th><th class="py-2 text-right">Acciones</th></tr></thead>
                    @forelse ($consumos as $c)
                    <tbody x-data="{ editar: false, vario: {{ $c->uso_vario ? 'true' : 'false' }} }" class="border-b last:border-0">
                        <tr x-show="!editar">
                            <td class="py-2 pr-3 whitespace-nowrap">{{ optional($c->fecha)->format('d/m/Y') }}</td>
                            <td class="py-2 pr-3">{{ $c->persona ?? '—' }} @if($c->uso_vario)<span class="text-[10px] bg-amber-50 text-amber-700 px-1.5 py-0.5 rounded-full">uso vario</span>@endif</td>
                            <td class="py-2 pr-3 text-center font-semibold">{{ rtrim(rtrim(number_format($c->galones,2),'0'),'.') }}@if((float)$c->galones == 0)<div class="text-[10px] text-azul-700 font-normal">sobrante</div>@endif</td>
                            @if($esLavar)<td class="py-2 pr-3 text-center">{{ $c->estanones_lavados ?? '—' }}</td><td class="py-2 pr-3 text-center">{{ $c->revisados ?? '—' }}</td><td class="py-2 pr-3 text-center">{{ $c->pendientes ?? '—' }}</td>@endif
                            <td class="py-2 pr-3 text-gray-500">{{ $c->nota ?: '—' }}</td>
                            <td class="py-2 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-3">
                                    <button type="button" @click="editar=true" title="Editar retiro" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="pencil" class="size-3.5"></i> Editar</button>
                                    @if(\App\Support\Reciclaje::esJefe())<form action="{{ route('reciclaje.solventes.consumo.borrar', [$solvente, $c]) }}" method="POST" data-confirm="¿Eliminar este retiro? El disponible se recalcula.">@csrf @method('DELETE')<input type="hidden" name="volver" value="{{ $volver }}"><button title="Eliminar retiro" class="inline-flex items-center gap-1 text-xs font-semibold text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i> Eliminar</button></form>@endif
                                </div>
                            </td>
                        </tr>
                        <tr x-show="editar" x-cloak class="bg-azul-50/60">
                            <td colspan="{{ $esLavar ? 8 : 5 }}" class="p-3">
                                <form action="{{ route('reciclaje.solventes.consumo.actualizar', [$solvente, $c]) }}" method="POST" class="space-y-3">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="volver" value="{{ $volver }}">
                                    <div class="grid md:grid-cols-4 gap-3 items-end">
                                        <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ optional($c->fecha)->format('Y-m-d') }}" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                                        <div><label class="block text-xs font-medium text-gray-500 mb-1">Persona</label><select name="persona" class="w-full rounded-lg border-gray-300 text-sm"><option value="">—</option>@if($c->persona && ! $personal->contains('nombre', $c->persona))<option value="{{ $c->persona }}" selected>{{ $c->persona }}</option>@endif @foreach ($personal as $per)<option value="{{ $per->nombre }}" @selected($c->persona===$per->nombre)>{{ $per->nombre }}</option>@endforeach</select></div>
                                        <div><label class="block text-xs font-medium text-gray-500 mb-1">Galones</label><input type="number" min="0" step="0.01" name="galones" value="{{ rtrim(rtrim(number_format($c->galones,2,'.',''),'0'),'.') }}" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                                        <label class="inline-flex items-center gap-2 pb-2"><input type="checkbox" name="uso_vario" value="1" x-model="vario" class="rounded text-azul-600"><span class="text-sm text-gray-700">Uso vario</span></label>
                                    </div>
                                    @if($esLavar)
                                    <div class="grid md:grid-cols-3 gap-3" x-show="!vario">
                                        <div><label class="block text-xs font-medium text-gray-500 mb-1">Estañones lavados</label><input type="number" min="0" name="estanones_lavados" value="{{ $c->estanones_lavados }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                        <div><label class="block text-xs font-medium text-gray-500 mb-1">Revisados</label><input type="number" min="0" name="revisados" value="{{ $c->revisados }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                        <div><label class="block text-xs font-medium text-gray-500 mb-1">Pendientes</label><input type="number" min="0" name="pendientes" value="{{ $c->pendientes }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                    </div>
                                    @endif
                                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Nota</label><input type="text" name="nota" value="{{ $c->nota }}" maxlength="255" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                    <div class="flex justify-end gap-2">
                                        <button type="button" @click="editar=false" class="px-3 py-2 text-xs font-semibold text-gray-500 hover:text-gray-700">Cancelar</button>
                                        <button class="inline-flex items-center gap-1.5 bg-azul-800 hover:bg-oro-500 text-white text-xs font-semibold px-4 py-2 rounded-lg"><i data-lucide="check" class="size-3.5"></i> Guardar cambios</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    </tbody>
                    @empty
                    <tbody><tr><td colspan="{{ $esLavar ? 8 : 5 }}" class="py-6 text-center text-gray-400">No hay retiros en el período seleccionado.</td></tr></tbody>
                    @endforelse
                </table>
            </div>
            <div class="mt-4">{{ $consumos->links() }}</div>
        </div>

        <div x-show="tab==='mensaje'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between mb-3"><h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="message-circle" class="size-4"></i> Mensaje para WhatsApp</h3><div class="flex items-center gap-2"><button type="button" onclick="reiCopiarSms()" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="copy" class="size-4"></i> Copiar</button><a id="reiWa" href="#" target="_blank" class="inline-flex items-center gap-2 bg-emerald-500 hover:bg-emerald-600 text-white text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="send" class="size-4"></i> Enviar por WhatsApp</a></div></div>
            <pre id="reiSms" class="bg-gray-50 border border-gray-200 rounded-lg p-4 text-sm text-gray-700 whitespace-pre-wrap break-words">{{ $solvente->textoSms() }}</pre>
        </div>
    </div>

    <script>
        var reiSmsTexto = @json($solvente->textoSms());
        document.getElementById('reiWa').href = 'https://wa.me/?text=' + encodeURIComponent(reiSmsTexto);
        function reiCopiarSms(){ navigator.clipboard.writeText(reiSmsTexto).then(function(){ Swal.fire({ icon:'success', title:'Copiado', timer:1000, showConfirmButton:false }); }); }
    </script>
</x-reciclaje.pagina>
