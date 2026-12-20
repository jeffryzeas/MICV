<x-reciclaje.pagina titulo="Pintura" activo="rec-pinturas">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <i data-lucide="paint-bucket" class="size-5 text-azul-800"></i>
                <h2 class="text-xl font-bold text-azul-950">{{ $pintura->nombre }}</h2>
                @if($pintura->codigo)<span class="font-mono text-xs text-gray-400">· {{ $pintura->codigo }}</span>@endif
                @if($pintura->porAgotarse())<span class="px-3 py-1 rounded-full text-xs font-bold bg-red-100 text-red-700">POR AGOTARSE</span>@endif
            </div>
            <div class="flex items-center gap-2"><a href="{{ route('reciclaje.pinturas.edit', $pintura) }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="pencil" class="size-4"></i> Editar</a><a href="{{ route('reciclaje.pinturas.index') }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm px-3 py-2 rounded-lg"><i data-lucide="arrow-left" class="size-4"></i> Volver</a></div>
        </div>
    </x-slot>

    <div class="max-w-6xl mx-auto" x-data="{ tab: '{{ request('tab', 'resumen') }}' }">
        <div class="flex flex-wrap gap-1 bg-white rounded-xl shadow p-1 mb-6">
            <button @click="tab='resumen'" :class="tab==='resumen' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="gauge" class="size-4"></i> Resumen</button>
            <button @click="tab='entrada'" :class="tab==='entrada' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="plus-circle" class="size-4"></i> Entrada</button>
            <button @click="tab='gasto'" :class="tab==='gasto' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="minus-circle" class="size-4"></i> Gasto / salida</button>
            <button @click="tab='historial'" :class="tab==='historial' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="history" class="size-4"></i> Historial</button>
        </div>

        <div x-show="tab==='resumen'" x-cloak class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl bg-azul-800/10 flex items-center justify-center shrink-0"><i data-lucide="package-plus" class="size-5 text-azul-800"></i></div><div><div class="text-xs text-gray-500">Total acumulado</div><div class="text-xl font-bold text-azul-950">{{ rtrim(rtrim(number_format($pintura->cubetas_total,2),'0'),'.') }} cub</div></div></div>
                <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl bg-amber-500/15 flex items-center justify-center shrink-0"><i data-lucide="trending-down" class="size-5 text-amber-600"></i></div><div><div class="text-xs text-gray-500">Gastado</div><div class="text-xl font-bold text-amber-600">{{ rtrim(rtrim(number_format($pintura->gastado(),2),'0'),'.') }} cub</div></div></div>
                <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl {{ $pintura->porAgotarse() ? 'bg-red-500/15' : 'bg-emerald-500/15' }} flex items-center justify-center shrink-0"><i data-lucide="paint-bucket" class="size-5 {{ $pintura->porAgotarse() ? 'text-red-600' : 'text-emerald-600' }}"></i></div><div><div class="text-xs text-gray-500">Disponible</div><div class="text-xl font-bold {{ $pintura->porAgotarse() ? 'text-red-600' : 'text-emerald-600' }}">{{ rtrim(rtrim(number_format($pintura->disponible(),2),'0'),'.') }} cub</div></div></div>
            </div>
            <div class="bg-azul-50 border border-azul-100 rounded-xl px-4 py-3 text-sm text-gray-600 flex gap-3"><i data-lucide="info" class="size-4 text-azul-800 mt-0.5 shrink-0"></i><div><strong>Módulo permanente:</strong> la pintura no se finaliza. Se conserva el mismo producto/código y cada nueva compra se registra como una entrada, manteniendo todo el historial.</div></div>
        </div>

        <div x-show="tab==='entrada'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between flex-wrap gap-3 mb-4"><h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="plus-circle" class="size-4"></i> Registrar entrada de cubetas</h3><span class="text-xs text-gray-500">Disponible actual: <strong>{{ rtrim(rtrim(number_format($pintura->disponible(),2),'0'),'.') }} cub</strong></span></div>
            <form action="{{ route('reciclaje.pinturas.entrada', $pintura) }}" method="POST" class="grid md:grid-cols-6 gap-3 items-end">
                @csrf
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ old('fecha', now()->format('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Cubetas que entran</label><input type="number" min="0.01" step="0.01" name="cubetas" value="{{ old('cubetas') }}" required placeholder="Ej. 5" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div class="md:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Descripción / procedencia</label><input type="text" name="descripcion" value="{{ old('descripcion') }}" placeholder="Ej. compra, proveedor, factura..." class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Responsable</label><select name="responsable" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="">—</option>@foreach ($personal as $per)<option value="{{ $per->nombre }}" @selected(old('responsable')===$per->nombre)>{{ $per->nombre }}</option>@endforeach</select></div>
                <button class="inline-flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="plus" class="size-4"></i> Registrar entrada</button>
            </form>
        </div>

        <div x-show="tab==='gasto'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between flex-wrap gap-3 mb-4"><h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="minus-circle" class="size-4"></i> Registrar gasto / salida</h3><span class="text-xs text-gray-500">Máximo disponible: <strong>{{ rtrim(rtrim(number_format($pintura->disponible(),2),'0'),'.') }} cub</strong></span></div>
            <form action="{{ route('reciclaje.pinturas.gasto', $pintura) }}" method="POST" class="grid md:grid-cols-6 gap-3 items-end">
                @csrf
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ old('fecha', now()->format('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Cubetas</label><input type="number" min="0.01" step="0.01" name="cubetas" value="{{ old('cubetas') }}" required placeholder="Ej. 1.5" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Estañones pintados</label><input type="number" min="0" name="estanones_pintados" value="{{ old('estanones_pintados') }}" placeholder="Ej. 94" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Color</label><input type="text" name="color" value="{{ old('color', $pintura->color) }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Responsable</label><select name="responsable" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="">—</option>@foreach ($personal as $per)<option value="{{ $per->nombre }}" @selected(old('responsable')===$per->nombre)>{{ $per->nombre }}</option>@endforeach</select></div>
                <button class="inline-flex items-center justify-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="plus" class="size-4"></i> Registrar gasto</button>
            </form>
            <p class="text-xs text-gray-400 mt-3">La salida se rechaza automáticamente si supera el stock disponible; el control se realiza dentro de una transacción para evitar saldos negativos.</p>
        </div>

        <div x-show="tab==='historial'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between flex-wrap gap-3 mb-4">
                <div><h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="history" class="size-4"></i> Historial de pintura</h3><p class="text-xs text-gray-400 mt-1">Se inicia mostrando el mes actual; amplíe el rango solo cuando lo necesite.</p></div>
                <a href="{{ route('reciclaje.pinturas.pdf', ['pintura'=>$pintura, 'desde'=>$desde, 'hasta'=>$hasta, 'tipo_historial'=>$tipoHistorial]) }}" target="_blank" class="inline-flex items-center gap-2 border border-red-200 text-red-700 hover:bg-red-50 text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="file-text" class="size-4"></i> PDF del período</a>
            </div>

            <form method="GET" class="grid sm:grid-cols-2 lg:grid-cols-8 gap-2 items-end mb-4 bg-gray-50 rounded-lg p-3">
                <input type="hidden" name="tab" value="historial">
                <div class="lg:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Desde</label><input type="date" name="desde" value="{{ $desde }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div class="lg:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Hasta</label><input type="date" name="hasta" value="{{ $hasta }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div class="lg:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Movimiento</label><select name="tipo_historial" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="todos" @selected($tipoHistorial==='todos')>Entradas y gastos</option><option value="entrada" @selected($tipoHistorial==='entrada')>Solo entradas</option><option value="gasto" @selected($tipoHistorial==='gasto')>Solo gastos</option></select></div>
                <button class="inline-flex items-center justify-center gap-1 bg-azul-800 hover:bg-oro-500 text-white text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="filter" class="size-3.5"></i> Filtrar</button>
                <a href="{{ route('reciclaje.pinturas.show', ['pintura'=>$pintura, 'tab'=>'historial']) }}" class="inline-flex items-center justify-center gap-1 border border-gray-300 hover:bg-white text-gray-600 text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="calendar-days" class="size-3.5"></i> Mes actual</a>
            </form>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-5">
                <div class="rounded-lg border border-emerald-100 bg-emerald-50 px-4 py-3"><div class="text-[11px] uppercase font-semibold text-emerald-700">Entradas período</div><div class="text-lg font-bold text-emerald-800">{{ rtrim(rtrim(number_format($totalEntradasPeriodo,2),'0'),'.') }} cub</div></div>
                <div class="rounded-lg border border-amber-100 bg-amber-50 px-4 py-3"><div class="text-[11px] uppercase font-semibold text-amber-700">Gastos período</div><div class="text-lg font-bold text-amber-800">{{ rtrim(rtrim(number_format($totalGastosPeriodo,2),'0'),'.') }} cub</div></div>
                <div class="rounded-lg border border-azul-100 bg-azul-50 px-4 py-3"><div class="text-[11px] uppercase font-semibold text-azul-700">Estañones pintados</div><div class="text-lg font-bold text-azul-900">{{ $totalPintadosPeriodo }}</div></div>
            </div>

            @php $volver = request()->fullUrlWithQuery(['tab' => 'historial']); $esAdmin = \App\Support\Reciclaje::esJefe(); @endphp
            @if($entradasHistorial)
            <div class="mb-6">
                <h4 class="text-xs font-bold uppercase text-emerald-700 mb-2 flex items-center gap-2"><i data-lucide="arrow-down-to-line" class="size-4"></i> Entradas</h4>
                <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Fecha</th><th class="py-2 pr-3 text-center">Cubetas</th><th class="py-2 pr-3">Descripción</th><th class="py-2 pr-3">Responsable</th><th class="py-2 text-right">Acciones</th></tr></thead>
                    @forelse($entradasHistorial as $en)
                    <tbody x-data="{ editar: false }" class="border-b last:border-0">
                        <tr x-show="!editar">
                            <td class="py-2 pr-3 whitespace-nowrap">{{ optional($en->fecha)->format('d/m/Y') }}</td>
                            <td class="py-2 pr-3 text-center font-semibold text-emerald-700">+{{ rtrim(rtrim(number_format($en->cubetas,2),'0'),'.') }}</td>
                            <td class="py-2 pr-3">{{ $en->descripcion ?? '—' }}</td>
                            <td class="py-2 pr-3">{{ $en->responsable ?? '—' }}</td>
                            <td class="py-2 text-right whitespace-nowrap"><div class="inline-flex items-center gap-3">
                                <button type="button" @click="editar=true" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="pencil" class="size-3.5"></i> Editar</button>
                                @if($esAdmin)<form action="{{ route('reciclaje.pinturas.entrada.borrar', [$pintura, $en]) }}" method="POST" data-confirm="¿Eliminar esta entrada? El total acumulado bajará {{ rtrim(rtrim(number_format($en->cubetas,2),'0'),'.') }} cub.">@csrf @method('DELETE')<input type="hidden" name="volver" value="{{ $volver }}"><button class="inline-flex items-center gap-1 text-xs font-semibold text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i> Eliminar</button></form>@endif
                            </div></td>
                        </tr>
                        <tr x-show="editar" x-cloak class="bg-emerald-50/60">
                            <td colspan="5" class="p-3">
                                <form action="{{ route('reciclaje.pinturas.entrada.actualizar', [$pintura, $en]) }}" method="POST" class="grid md:grid-cols-6 gap-3 items-end">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="volver" value="{{ $volver }}">
                                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ optional($en->fecha)->format('Y-m-d') }}" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Cubetas</label><input type="number" min="0.01" step="0.01" name="cubetas" value="{{ rtrim(rtrim(number_format($en->cubetas,2,'.',''),'0'),'.') }}" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                                    <div class="md:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Descripción</label><input type="text" name="descripcion" value="{{ $en->descripcion }}" maxlength="255" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Responsable</label><select name="responsable" class="w-full rounded-lg border-gray-300 text-sm"><option value="">—</option>@if($en->responsable && ! $personal->contains('nombre', $en->responsable))<option value="{{ $en->responsable }}" selected>{{ $en->responsable }}</option>@endif @foreach ($personal as $per)<option value="{{ $per->nombre }}" @selected($en->responsable===$per->nombre)>{{ $per->nombre }}</option>@endforeach</select></div>
                                    <div class="flex gap-2 justify-end"><button type="button" @click="editar=false" class="px-2 py-2 text-xs font-semibold text-gray-500">Cancelar</button><button class="inline-flex items-center gap-1.5 bg-azul-800 hover:bg-oro-500 text-white text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="check" class="size-3.5"></i> Guardar</button></div>
                                </form>
                            </td>
                        </tr>
                    </tbody>
                    @empty
                    <tbody><tr><td colspan="5" class="py-5 text-center text-gray-400">Sin entradas en el período.</td></tr></tbody>
                    @endforelse
                </table></div><div class="mt-3">{{ $entradasHistorial->links() }}</div>
            </div>
            @endif

            @if($gastosHistorial)
            <div>
                <h4 class="text-xs font-bold uppercase text-amber-700 mb-2 flex items-center gap-2"><i data-lucide="arrow-up-from-line" class="size-4"></i> Gastos / salidas</h4>
                <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Fecha</th><th class="py-2 pr-3 text-center">Cubetas</th><th class="py-2 pr-3 text-center">Pintados</th><th class="py-2 pr-3">Color</th><th class="py-2 pr-3">Responsable</th><th class="py-2 pr-3">Nota</th><th class="py-2 text-right">Acciones</th></tr></thead>
                    @forelse($gastosHistorial as $g)
                    <tbody x-data="{ editar: false }" class="border-b last:border-0">
                        <tr x-show="!editar">
                            <td class="py-2 pr-3 whitespace-nowrap">{{ optional($g->fecha)->format('d/m/Y') }}</td>
                            <td class="py-2 pr-3 text-center font-semibold text-amber-700">-{{ rtrim(rtrim(number_format($g->cubetas,2),'0'),'.') }}</td>
                            <td class="py-2 pr-3 text-center">{{ $g->estanones_pintados ?? '—' }}</td>
                            <td class="py-2 pr-3">{{ $g->color ?? '—' }}</td>
                            <td class="py-2 pr-3">{{ $g->responsable ?? '—' }}</td>
                            <td class="py-2 pr-3 text-gray-500">{{ $g->nota ?: '—' }}</td>
                            <td class="py-2 text-right whitespace-nowrap"><div class="inline-flex items-center gap-3">
                                <button type="button" @click="editar=true" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="pencil" class="size-3.5"></i> Editar</button>
                                @if($esAdmin)<form action="{{ route('reciclaje.pinturas.gasto.borrar', [$pintura, $g]) }}" method="POST" data-confirm="¿Eliminar este gasto? Las cubetas vuelven al disponible.">@csrf @method('DELETE')<input type="hidden" name="volver" value="{{ $volver }}"><button class="inline-flex items-center gap-1 text-xs font-semibold text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i> Eliminar</button></form>@endif
                            </div></td>
                        </tr>
                        <tr x-show="editar" x-cloak class="bg-amber-50/60">
                            <td colspan="7" class="p-3">
                                <form action="{{ route('reciclaje.pinturas.gasto.actualizar', [$pintura, $g]) }}" method="POST" class="grid md:grid-cols-6 gap-3 items-end">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="volver" value="{{ $volver }}">
                                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ optional($g->fecha)->format('Y-m-d') }}" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Cubetas</label><input type="number" min="0.01" step="0.01" name="cubetas" value="{{ rtrim(rtrim(number_format($g->cubetas,2,'.',''),'0'),'.') }}" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Estañones pintados</label><input type="number" min="0" name="estanones_pintados" value="{{ $g->estanones_pintados }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Color</label><input type="text" name="color" value="{{ $g->color }}" maxlength="255" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Responsable</label><select name="responsable" class="w-full rounded-lg border-gray-300 text-sm"><option value="">—</option>@if($g->responsable && ! $personal->contains('nombre', $g->responsable))<option value="{{ $g->responsable }}" selected>{{ $g->responsable }}</option>@endif @foreach ($personal as $per)<option value="{{ $per->nombre }}" @selected($g->responsable===$per->nombre)>{{ $per->nombre }}</option>@endforeach</select></div>
                                    <div><label class="block text-xs font-medium text-gray-500 mb-1">Nota</label><input type="text" name="nota" value="{{ $g->nota }}" maxlength="255" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                    <div class="md:col-span-6 flex gap-2 justify-end"><button type="button" @click="editar=false" class="px-2 py-2 text-xs font-semibold text-gray-500">Cancelar</button><button class="inline-flex items-center gap-1.5 bg-azul-800 hover:bg-oro-500 text-white text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="check" class="size-3.5"></i> Guardar cambios</button></div>
                                </form>
                            </td>
                        </tr>
                    </tbody>
                    @empty
                    <tbody><tr><td colspan="7" class="py-5 text-center text-gray-400">Sin gastos en el período.</td></tr></tbody>
                    @endforelse
                </table></div><div class="mt-3">{{ $gastosHistorial->links() }}</div>
            </div>
            @endif
        </div>
    </div>
</x-reciclaje.pagina>
