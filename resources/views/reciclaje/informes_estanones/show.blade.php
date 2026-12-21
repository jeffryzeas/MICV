<x-reciclaje.pagina titulo="Informe {{ $informe->codigo }}" activo="rec-informes_estanones">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <i data-lucide="file-spreadsheet" class="size-5 text-azul-800"></i>
                    <h2 class="text-xl font-bold text-azul-950">Informe de Estañones {{ $informe->numeroTexto() }}</h2>
                </div>
                <p class="text-sm text-gray-500 mt-1">{{ $informe->codigo }} · {{ ucfirst($informe->periodo->locale('es')->translatedFormat('F Y')) }}</p>
            </div>
            <div class="flex items-center gap-2">
                <form method="POST" action="{{ route('reciclaje.informes-estanones.sincronizar', $informe) }}">@csrf
                    <button class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="refresh-cw" class="size-4"></i> Actualizar desde boletas</button>
                </form>
                <a href="{{ route('reciclaje.informes-estanones.pdf', $informe) }}" class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="download" class="size-4"></i> Descargar PDF</a>
                <a href="{{ route('reciclaje.informes-estanones.index') }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm px-4 py-2 rounded-lg"><i data-lucide="arrow-left" class="size-4"></i> Volver</a>
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto space-y-6">
        @if(session('ok'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('ok') }}</div>@endif
        @if($errors->any())<div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl shadow p-5"><div class="text-xs uppercase text-gray-400 font-semibold">Boletas incluidas</div><div class="text-2xl font-bold text-azul-950 mt-1">{{ $resumen['boletas'] }}</div></div>
            <div class="bg-white rounded-xl shadow p-5"><div class="text-xs uppercase text-gray-400 font-semibold">Líneas de recolección</div><div class="text-2xl font-bold text-azul-950 mt-1">{{ $resumen['lineas'] }}</div></div>
            <div class="bg-white rounded-xl shadow p-5"><div class="text-xs uppercase text-gray-400 font-semibold">Cantidad total</div><div class="text-2xl font-bold text-emerald-700 mt-1">{{ number_format($resumen['cantidad'], 0) }}</div></div>
            <div class="bg-white rounded-xl shadow p-5"><div class="text-xs uppercase text-gray-400 font-semibold">Peso registrado</div><div class="text-2xl font-bold text-azul-800 mt-1">{{ rtrim(rtrim(number_format($resumen['peso'], 2), '0'), '.') }}</div></div>
        </div>

        <div class="bg-white rounded-xl shadow p-6">
            <div class="grid md:grid-cols-4 gap-4">
                <div><div class="text-xs uppercase text-gray-400 font-semibold">Informe N.º</div><div class="font-bold text-lg text-azul-950">{{ $informe->numeroTexto() }}</div></div>
                <div><div class="text-xs uppercase text-gray-400 font-semibold">Código</div><div class="font-mono font-bold text-azul-800">{{ $informe->codigo }}</div></div>
                <div><div class="text-xs uppercase text-gray-400 font-semibold">Período</div><div class="font-semibold">{{ ucfirst($informe->periodo->locale('es')->translatedFormat('F Y')) }}</div></div>
                <div><div class="text-xs uppercase text-gray-400 font-semibold">Fecha del informe</div><div class="font-semibold">{{ optional($informe->fecha_informe)->format('d/m/Y') }}</div></div>
            </div>
        </div>

        <div class="grid lg:grid-cols-[1.2fr_.8fr] gap-6">
            <div class="bg-white rounded-xl shadow p-6">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 mb-4"><i data-lucide="stamp" class="size-4"></i> Autorización</h3>
                <form method="POST" action="{{ route('reciclaje.informes-estanones.firmas', $informe) }}" class="space-y-4">
                    @csrf @method('PUT')
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Autorizado por</label>
                        <select name="aprobado_nombre" class="w-full rounded-lg border-gray-300 text-sm">
                            <option value="">Sin seleccionar</option>
                            @if($informe->aprobado_nombre && !$personal->contains('nombre', $informe->aprobado_nombre))<option value="{{ $informe->aprobado_nombre }}" selected>{{ $informe->aprobado_nombre }}</option>@endif
                            @foreach($personal as $p)<option value="{{ $p->nombre }}" @selected($informe->aprobado_nombre === $p->nombre)>{{ $p->nombre }}{{ $p->cargos() ? ' · '.$p->cargosTexto() : '' }}{{ !$p->activo ? ' · Inactivo' : '' }}</option>@endforeach
                        </select>
                        <p class="text-xs text-gray-400 mt-1">Si no selecciona a nadie, el espacio de autorización saldrá en blanco.</p>
                    </div>
                    <div class="flex justify-end"><button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="save" class="size-4"></i> Guardar autorización</button></div>
                </form>
            </div>

            <div class="bg-white rounded-xl shadow p-6">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 mb-4"><i data-lucide="message-square-plus" class="size-4"></i> Comentario masivo</h3>
                <form method="POST" action="{{ route('reciclaje.informes-estanones.comentario-masivo', $informe) }}" class="space-y-3">
                    @csrf
                    <div class="grid sm:grid-cols-2 gap-3">
                        <div><label class="block text-xs text-gray-500 mb-1">Aplicar a</label><select name="alcance" id="alcanceComentario" class="w-full rounded-lg border-gray-300 text-sm"><option value="todo">Todas las líneas</option><option value="boleta">Una boleta</option></select></div>
                        <div id="campoBoletaComentario" style="display:none"><label class="block text-xs text-gray-500 mb-1">N.º de boleta</label><select name="boleta_numero" class="w-full rounded-lg border-gray-300 text-sm"><option value="">Seleccione</option>@foreach($boletas as $num)<option value="{{ $num }}">{{ $num }}</option>@endforeach</select></div>
                    </div>
                    <textarea name="comentario" rows="2" required placeholder="Comentario que desea aplicar…" class="w-full rounded-lg border-gray-300 text-sm"></textarea>
                    <div class="flex flex-wrap items-center justify-between gap-3"><select name="modo" class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm"><option value="agregar">Agregar al comentario existente</option><option value="reemplazar">Reemplazar comentario manual</option></select><button class="bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg">Aplicar</button></div>
                </form>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
                <div>
                    <h3 class="font-bold text-azul-950">Detalle de recolección</h3>
                    <p class="text-xs text-gray-500 mt-1">“Otro” de la boleta se conserva como comentario original. Puede añadir un comentario adicional en cada línea.</p>
                </div>
                <div class="text-xs font-semibold text-emerald-700 bg-emerald-50 px-3 py-2 rounded-lg">Solo RECOLECCIÓN</div>
            </div>

            <form method="POST" action="{{ route('reciclaje.informes-estanones.comentarios', $informe) }}">
                @csrf @method('PUT')
                <div class="overflow-x-auto border rounded-lg">
                    <table class="w-full text-sm min-w-[1200px]">
                        <thead class="bg-azul-50 text-azul-800">
                            <tr>
                                <th class="px-3 py-2 text-left w-28">N.º Boleta</th>
                                <th class="px-3 py-2 text-left w-28">Fecha</th>
                                <th class="px-3 py-2 text-left min-w-[210px]">Proveedor</th>
                                <th class="px-3 py-2 text-left">Tipo de envase</th>
                                <th class="px-3 py-2 text-center w-24">Cantidad</th>
                                <th class="px-3 py-2 text-center w-24">Peso</th>
                                <th class="px-3 py-2 text-left min-w-[330px]">Comentario</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                        @forelse($informe->lineas as $linea)
                            <tr class="align-top">
                                <td class="px-3 py-3 font-mono font-semibold text-azul-800">{{ $linea->boleta_numero }}</td>
                                <td class="px-3 py-3 text-gray-600">{{ optional($linea->boleta_fecha)->format('d/m/Y') }}</td>
                                <td class="px-3 py-3 font-medium">{{ $informe->proveedor_nombre }}</td>
                                <td class="px-3 py-3 font-medium">{{ $linea->tipo_envase }}</td>
                                <td class="px-3 py-3 text-center font-bold">{{ $linea->cantidad }}</td>
                                <td class="px-3 py-3 text-center">{{ $linea->peso !== null ? rtrim(rtrim(number_format((float)$linea->peso, 2), '0'), '.') : '—' }}</td>
                                <td class="px-3 py-2">
                                    @if($linea->comentario_origen)<div class="text-xs text-gray-500 mb-1"><span class="font-semibold">Boleta:</span> {{ $linea->comentario_origen }}</div>@endif
                                    <input type="text" name="comentarios[{{ $linea->id }}]" value="{{ $linea->comentario_manual }}" placeholder="Comentario adicional…" class="w-full rounded-lg border-gray-300 text-sm">
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-10 text-center text-gray-400">No hay líneas de recolección para este proveedor en el mes seleccionado.</td></tr>
                        @endforelse
                        </tbody>
                        @if($informe->lineas->isNotEmpty())
                        <tfoot class="bg-gray-50 font-bold"><tr><td colspan="4" class="px-3 py-3 text-right">TOTALES</td><td class="px-3 py-3 text-center">{{ number_format($resumen['cantidad'],0) }}</td><td class="px-3 py-3 text-center">{{ rtrim(rtrim(number_format($resumen['peso'],2),'0'),'.') }}</td><td></td></tr></tfoot>
                        @endif
                    </table>
                </div>
                @if($informe->lineas->isNotEmpty())<div class="flex justify-end mt-4"><button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="save" class="size-4"></i> Guardar comentarios individuales</button></div>@endif
            </form>
        </div>
    </div>

    @push('scripts')
    <script>
        (function(){
            const alcance = document.getElementById('alcanceComentario');
            const campo = document.getElementById('campoBoletaComentario');
            function actualizar(){ if(campo) campo.style.display = alcance?.value === 'boleta' ? 'block' : 'none'; }
            alcance?.addEventListener('change', actualizar); actualizar();
        })();
    </script>
    @endpush
</x-reciclaje.pagina>
