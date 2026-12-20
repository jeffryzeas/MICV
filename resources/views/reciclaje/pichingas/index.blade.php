<x-reciclaje.pagina titulo="Pichingas" activo="rec-pichingas">
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3 flex-wrap">
            <div class="flex items-center gap-2">
                <i data-lucide="package-check" class="size-5 text-azul-800"></i>
                <h2 class="text-xl font-bold text-azul-950">Lavado de Pichingas</h2>
            </div>
            <a href="{{ route('reciclaje.pichingas.historial') }}" class="inline-flex items-center gap-2 border border-gray-300 bg-white hover:bg-gray-50 text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="history" class="size-4"></i> Historial</a>
        </div>
    </x-slot>

    @php
        $tabInicial = in_array(request('tab'), ['registrar', 'inventario', 'movimientos', 'catalogo', 'mensaje'], true) ? request('tab') : 'registrar';
        $opInicial = old('cuenta') === '0' ? 'informativo' : old('movimiento', request('op', 'lavada'));
        if (! in_array($opInicial, ['lavada', 'salida', 'informativo'], true)) $opInicial = 'lavada';
        // Tipos para lavar: activos. Tipos para sacar: los que tienen stock.
        $paraLavar = $inventario->filter(fn ($i) => $i->activo)->values();
        $paraSacar = $inventario->filter(fn ($i) => $i->disponible > 0)->values();
    @endphp

    <div class="max-w-6xl mx-auto" x-data="{ tab: '{{ $tabInicial }}' }">

        {{-- Pestañas --}}
        <div class="flex flex-wrap gap-1 bg-white rounded-xl shadow p-1 mb-6">
            <button type="button" @click="tab='registrar'" :class="tab==='registrar' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="circle-plus" class="size-4"></i> Registrar</button>
            <button type="button" @click="tab='inventario'" :class="tab==='inventario' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="boxes" class="size-4"></i> Inventario</button>
            <button type="button" @click="tab='movimientos'" :class="tab==='movimientos' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="list-checks" class="size-4"></i> Movimientos del día</button>
            <button type="button" @click="tab='catalogo'" :class="tab==='catalogo' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="tags" class="size-4"></i> Catálogo de tipos</button>
            <button type="button" @click="tab='mensaje'" :class="tab==='mensaje' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="message-circle" class="size-4"></i> Mensaje</button>
        </div>

        {{-- ================= REGISTRAR (pantalla de inicio) ================= --}}
        <div x-show="tab==='registrar'" x-cloak
             x-data="{ op: '{{ $opInicial }}', tipo: @js(old('tipo', '')) }"
             class="max-w-4xl mx-auto">

            <div class="bg-white rounded-xl shadow p-6">
                {{-- 1. ¿Qué va a registrar? --}}
                <div class="grid grid-cols-2 gap-3 mb-6">
                    <button type="button" @click="op='lavada'; tipo=''" :class="op==='lavada' ? 'bg-emerald-600 text-white border-emerald-600 shadow' : 'bg-white text-emerald-700 border-emerald-200 hover:bg-emerald-50'" class="rounded-xl border-2 px-4 py-5 text-center transition">
                        <i data-lucide="arrow-down-to-line" class="size-7 mx-auto"></i>
                        <div class="text-lg font-bold mt-1">Registrar lavados</div>
                        <div class="text-xs opacity-80">Suma al inventario</div>
                    </button>
                    <button type="button" @click="op='salida'; tipo=''" :class="op==='salida' ? 'bg-amber-500 text-white border-amber-500 shadow' : 'bg-white text-amber-700 border-amber-200 hover:bg-amber-50'" class="rounded-xl border-2 px-4 py-5 text-center transition">
                        <i data-lucide="arrow-up-from-line" class="size-7 mx-auto"></i>
                        <div class="text-lg font-bold mt-1">Registrar salida</div>
                        <div class="text-xs opacity-80">Resta del inventario</div>
                    </button>
                </div>

                {{-- LAVADO / SALIDA --}}
                <form x-show="op!=='informativo'" action="{{ route('reciclaje.pichingas.store') }}" method="POST" class="space-y-5">
                    @csrf
                    <input type="hidden" name="movimiento" :value="op">
                    <input type="hidden" name="cuenta" value="1">
                    
                    {{-- 2. Tipo de pichinga (lista igual que responsable) --}}
                    <div class="grid md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Tipo de pichinga</label>
                            <select x-show="op==='lavada'" name="tipo" x-model="tipo" :disabled="op!=='lavada'" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
                                <option value="">— Elegí el tipo —</option>
                                @foreach($paraLavar as $i)<option value="{{ $i->tipo }}">{{ $i->tipo }} (hay {{ $i->disponible }})</option>@endforeach
                            </select>
                            <select x-show="op==='salida'" x-cloak name="tipo" x-model="tipo" :disabled="op!=='salida'" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
                                <option value="">— Elegí el tipo —</option>
                                @foreach($paraSacar as $i)<option value="{{ $i->tipo }}">{{ $i->tipo }} (disponible {{ $i->disponible }})</option>@endforeach
                            </select>
                            @if($paraLavar->isEmpty())<p x-show="op==='lavada'" class="text-[11px] text-gray-400 mt-1">No hay tipos. Agréguelos en <button type="button" @click="tab='catalogo'" class="font-semibold text-azul-800 underline">Catálogo de tipos</button>.</p>@endif
                            @if($paraSacar->isEmpty())<p x-show="op==='salida'" x-cloak class="text-[11px] text-gray-400 mt-1">No hay pichingas disponibles para sacar.</p>@endif
                        </div>
                        <div><label class="block text-xs font-medium text-gray-500 mb-1">Responsable</label><select name="responsable" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="">— Elegí —</option>@foreach($personal as $per)<option value="{{ $per->nombre }}" @selected(old('responsable', request('responsable'))===$per->nombre)>{{ $per->nombre }}</option>@endforeach</select></div>
                    </div>

                    {{-- 3. Datos --}}
                    <div class="grid md:grid-cols-3 gap-3 items-end">
                        <div><label class="block text-xs font-medium text-gray-500 mb-1">Cantidad</label><input type="number" name="cantidad" min="1" step="1" value="{{ old('cantidad') }}" required placeholder="0" class="w-full rounded-lg border-gray-300 text-lg font-bold focus:border-azul-600 focus:ring-azul-600"></div>
                        <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ old('fecha', $fecha->format('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                        <div><label class="block text-xs font-medium text-gray-500 mb-1">Nota</label><input type="text" name="nota" value="{{ old('nota') }}" maxlength="255" placeholder="Opcional" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                    </div>

                    <div class="flex items-center justify-between gap-3 flex-wrap">
                        <p class="text-xs text-gray-500"><span x-show="!tipo">Elija el tipo de pichinga.</span><span x-show="tipo" x-cloak>Seleccionado: <strong x-text="tipo"></strong></span></p>
                        <button :disabled="!tipo" :class="op==='lavada' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-amber-500 hover:bg-amber-600'" class="inline-flex items-center gap-2 text-white text-sm font-semibold px-6 py-2.5 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed">
                            <i data-lucide="save" class="size-4"></i><span x-text="op==='lavada' ? 'Guardar lavado' : 'Guardar salida'"></span>
                        </button>
                    </div>
                </form>

                {{-- INFORMATIVO (opción secundaria) --}}
                <div class="mt-6 pt-4 border-t border-gray-100">
                    <button type="button" x-show="op!=='informativo'" @click="op='informativo'" class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-500 hover:text-azul-800"><i data-lucide="clipboard-plus" class="size-3.5"></i> Registro informativo (no cuenta en inventario)</button>
                    <form x-show="op==='informativo'" x-cloak action="{{ route('reciclaje.pichingas.store') }}" method="POST" class="space-y-3">
                        @csrf
                        <input type="hidden" name="movimiento" value="lavada">
                        <input type="hidden" name="cuenta" value="0">
                        <div class="flex items-center justify-between"><h4 class="text-xs font-bold uppercase text-azul-800">Registro informativo · no suma ni resta</h4><button type="button" @click="op='lavada'" class="text-xs font-semibold text-gray-500 hover:text-gray-700">Cerrar</button></div>
                        <div class="grid md:grid-cols-4 gap-3 items-end">
                            <div class="md:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Descripción</label><input type="text" name="tipo" value="{{ old('cuenta') === '0' ? old('tipo') : '' }}" required maxlength="255" placeholder="Ej. Pedido especial" class="w-full rounded-lg border-gray-300 text-sm"></div>
                            <div><label class="block text-xs font-medium text-gray-500 mb-1">Cantidad</label><input type="number" name="cantidad" min="1" step="1" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                            <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ $fecha->format('Y-m-d') }}" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                            <div><label class="block text-xs font-medium text-gray-500 mb-1">Responsable</label><select name="responsable" class="w-full rounded-lg border-gray-300 text-sm"><option value="">—</option>@foreach($personal as $per)<option value="{{ $per->nombre }}">{{ $per->nombre }}</option>@endforeach</select></div>
                            <div class="md:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Nota</label><input type="text" name="nota" maxlength="255" class="w-full rounded-lg border-gray-300 text-sm"></div>
                            <button class="inline-flex items-center justify-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="save" class="size-4"></i> Guardar</button>
                        </div>
                    </form>
                </div>
            </div>

        </div>

        {{-- ================= INVENTARIO ================= --}}
        <div x-show="tab==='inventario'" x-cloak class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl bg-emerald-500/15 flex items-center justify-center shrink-0"><i data-lucide="arrow-down-to-line" class="size-5 text-emerald-600"></i></div><div><div class="text-xs text-gray-500">Lavadas hoy</div><div class="text-xl font-bold text-emerald-700">{{ $resumenDia['lavadas'] }}</div></div></div>
                <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl bg-amber-500/15 flex items-center justify-center shrink-0"><i data-lucide="arrow-up-from-line" class="size-5 text-amber-600"></i></div><div><div class="text-xs text-gray-500">Salidas hoy</div><div class="text-xl font-bold text-amber-600">{{ $resumenDia['salidas'] }}</div></div></div>
                <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl bg-azul-800/10 flex items-center justify-center shrink-0"><i data-lucide="boxes" class="size-5 text-azul-800"></i></div><div><div class="text-xs text-gray-500">Disponible total</div><div class="text-xl font-bold text-azul-950">{{ $resumenDia['stock'] }}</div></div></div>
            </div>
            <div class="bg-white rounded-xl shadow p-6">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 mb-4"><i data-lucide="boxes" class="size-4"></i> Existencias por tipo</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Tipo</th><th class="py-2 pr-3 text-center">Lavadas</th><th class="py-2 pr-3 text-center">Salidas</th><th class="py-2 pr-3 text-center">Disponible</th></tr></thead>
                        <tbody>
                        @forelse($inventario->filter(fn ($i) => $i->activo || $i->disponible > 0) as $i)
                            <tr class="border-b last:border-0"><td class="py-2.5 pr-3 font-medium text-gray-900">{{ $i->tipo }}@if(! $i->activo) <span class="text-[10px] bg-gray-100 text-gray-500 px-1.5 py-0.5 rounded-full">inactivo</span>@endif</td><td class="py-2.5 pr-3 text-center text-emerald-700 font-semibold">{{ $i->lavadas }}</td><td class="py-2.5 pr-3 text-center text-amber-700 font-semibold">{{ $i->salidas }}</td><td class="py-2.5 pr-3 text-center text-base font-bold {{ $i->disponible > 0 ? 'text-azul-950' : 'text-gray-400' }}">{{ $i->disponible }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="py-8 text-center text-gray-400">Todavía no hay inventario.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ================= MOVIMIENTOS DEL DÍA ================= --}}
        <div x-show="tab==='movimientos'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
                <div><h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="list-checks" class="size-4"></i> Movimientos del {{ $fecha->format('d/m/Y') }}</h3><p class="text-xs text-gray-400 mt-1">Si se equivocó, use Editar o Eliminar.</p></div>
                <form method="GET" class="flex items-center gap-2"><input type="hidden" name="tab" value="movimientos"><input type="date" name="fecha" value="{{ $fecha->format('Y-m-d') }}" class="rounded-lg border-gray-300 text-sm"><button class="inline-flex items-center gap-1 bg-azul-800 hover:bg-oro-500 text-white text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="filter" class="size-3.5"></i> Ver</button></form>
            </div>
            @php $volverMov = request()->fullUrlWithQuery(['tab' => 'movimientos']); @endphp
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Tipo</th><th class="py-2 pr-3">Operación</th><th class="py-2 pr-3 text-center">Cantidad</th><th class="py-2 pr-3">Responsable</th><th class="py-2 pr-3">Nota</th><th class="py-2 text-right">Acciones</th></tr></thead>
                    @forelse($movs as $m)
                        @include('reciclaje.pichingas._fila_movimiento', ['m' => $m, 'volver' => $volverMov, 'mostrarFecha' => false, 'mostrarTipo' => true, 'mostrarOperacion' => true, 'columnas' => 6])
                    @empty
                        <tbody><tr><td colspan="6" class="py-8 text-center text-gray-400">No hay movimientos en esta fecha.</td></tr></tbody>
                    @endforelse
                </table>
            </div>
        </div>

        {{-- ================= CATÁLOGO DE TIPOS ================= --}}
        <div x-show="tab==='catalogo'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="tags" class="size-4"></i> Catálogo de tipos</h3>
                <span class="text-xs text-gray-500">{{ $tiposCatalogo->where('activo', true)->count() }} activo(s) · ordenados por nombre</span>
            </div>

            <form action="{{ route('reciclaje.pichingas.tipo') }}" method="POST" class="grid md:grid-cols-[1fr_auto] gap-3 items-end mb-5 bg-gray-50 rounded-lg p-3">
                @csrf
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Agregar nuevo tipo</label><input type="text" name="nombre" required maxlength="255" placeholder="Ej. Pichinga 20 L azul" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <button class="inline-flex justify-center items-center gap-2 bg-oro-500 hover:bg-oro-700 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="plus" class="size-4"></i> Agregar tipo</button>
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Tipo</th><th class="py-2 pr-3 text-center">Lavadas</th><th class="py-2 pr-3 text-center">Salidas</th><th class="py-2 pr-3 text-center">Disponible</th><th class="py-2 pr-3 text-center">Estado</th><th class="py-2 text-right">Acciones</th></tr></thead>
                    @forelse($tiposCatalogo as $t)
                        @php $inv = $inventario->firstWhere('tipo', $t->nombre); $stockTipo = (int) ($inv->disponible ?? 0); @endphp
                        <tbody x-data="{ editar: false }" class="border-b last:border-0">
                            <tr x-show="!editar" class="{{ $t->activo ? '' : 'opacity-60' }}">
                                <td class="py-2.5 pr-3 font-medium text-gray-900">{{ $t->nombre }}</td>
                                <td class="py-2.5 pr-3 text-center text-emerald-700 font-semibold">{{ (int) ($inv->lavadas ?? 0) }}</td>
                                <td class="py-2.5 pr-3 text-center text-amber-700 font-semibold">{{ (int) ($inv->salidas ?? 0) }}</td>
                                <td class="py-2.5 pr-3 text-center text-base font-bold {{ $stockTipo > 0 ? 'text-azul-950' : 'text-gray-400' }}">{{ $stockTipo }}</td>
                                <td class="py-2.5 pr-3 text-center"><span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $t->activo ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ $t->activo ? 'Activo' : 'Inactivo' }}</span></td>
                                <td class="py-2.5 text-right whitespace-nowrap">
                                    @if(\App\Support\Reciclaje::esJefe())
                                        <div class="inline-flex items-center gap-3">
                                            <button type="button" @click="editar=true" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="pencil" class="size-3.5"></i> Editar</button>
                                            <form action="{{ route('reciclaje.pichingas.tipo.estado', $t) }}" method="POST" class="inline">@csrf @method('PATCH')<button class="inline-flex items-center gap-1 text-xs font-semibold {{ $t->activo ? 'text-amber-700' : 'text-emerald-700' }}"><i data-lucide="power" class="size-3.5"></i> {{ $t->activo ? 'Desactivar' : 'Activar' }}</button></form>
                                            <form action="{{ route('reciclaje.pichingas.tipo.borrar', $t) }}" method="POST" class="inline" data-confirm="¿Eliminar este tipo del catálogo? El historial se conserva.">@csrf @method('DELETE')<button @disabled($stockTipo !== 0) title="{{ $stockTipo !== 0 ? 'Debe dejar el stock en 0 antes de eliminar' : 'Eliminar tipo' }}" class="inline-flex items-center gap-1 text-xs font-semibold {{ $stockTipo !== 0 ? 'text-gray-300 cursor-not-allowed' : 'text-red-500 hover:text-red-700' }}"><i data-lucide="trash-2" class="size-3.5"></i> Eliminar</button></form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                            @if(\App\Support\Reciclaje::esJefe())
                            <tr x-show="editar" x-cloak class="bg-azul-50/60">
                                <td colspan="6" class="p-3">
                                    <form action="{{ route('reciclaje.pichingas.tipo.actualizar', $t) }}" method="POST" class="flex items-center gap-2 flex-wrap">
                                        @csrf @method('PUT')
                                        <input type="text" name="nombre" value="{{ $t->nombre }}" maxlength="255" required class="flex-1 min-w-[220px] rounded-lg border-gray-300 text-sm">
                                        <button type="button" @click="editar=false" class="px-2 py-2 text-xs font-semibold text-gray-500">Cancelar</button>
                                        <button class="inline-flex items-center gap-1.5 bg-azul-800 hover:bg-oro-500 text-white text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="check" class="size-3.5"></i> Guardar</button>
                                    </form>
                                    <p class="text-[11px] text-gray-400 mt-2">Al renombrar, el historial también se renombra para no perder el inventario.</p>
                                </td>
                            </tr>
                            @endif
                        </tbody>
                    @empty
                        <tbody><tr><td colspan="6" class="py-8 text-center text-gray-400">No hay tipos registrados todavía.</td></tr></tbody>
                    @endforelse
                </table>
            </div>
        </div>

        {{-- ================= MENSAJE ================= --}}
        <div x-show="tab==='mensaje'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="message-circle" class="size-4"></i> Mensaje para WhatsApp</h3>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="reiCopiar()" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="copy" class="size-4"></i> Copiar</button>
                    <a id="reiWa" href="#" target="_blank" class="inline-flex items-center gap-2 bg-emerald-500 hover:bg-emerald-600 text-white text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="send" class="size-4"></i> Enviar por WhatsApp</a>
                </div>
            </div>
            <form method="GET" class="grid sm:grid-cols-[200px_1fr_auto] gap-2 items-end mb-4 bg-gray-50 rounded-lg p-3">
                <input type="hidden" name="tab" value="mensaje">
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ $fecha->format('Y-m-d') }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Responsable</label><select name="responsable" class="w-full rounded-lg border-gray-300 text-sm"><option value="">Todos</option>@foreach ($responsables as $r)<option value="{{ $r }}" @selected(request('responsable')===$r)>{{ $r }}</option>@endforeach</select></div>
                <button class="inline-flex items-center justify-center gap-1 bg-azul-800 hover:bg-oro-500 text-white text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="refresh-cw" class="size-3.5"></i> Actualizar</button>
            </form>
            <textarea id="reiSms" oninput="reiAct()" class="w-full min-h-[340px] font-mono text-sm leading-6 text-gray-800 bg-gray-50 border border-gray-200 rounded-lg p-4 focus:border-azul-600 focus:ring-azul-600">{{ $sms }}</textarea>
        </div>
    </div>

    <script>
        function reiAct(){
            const t = document.getElementById('reiSms');
            const wa = document.getElementById('reiWa');
            if (t && wa) wa.href = 'https://wa.me/?text=' + encodeURIComponent(t.value);
        }
        function reiCopiar(){
            const t = document.getElementById('reiSms');
            if (!t) return;
            navigator.clipboard.writeText(t.value).then(function(){
                Swal.fire({icon:'success', title:'Copiado', timer:1000, showConfirmButton:false});
            });
        }
        document.addEventListener('DOMContentLoaded', reiAct);
    </script>
</x-reciclaje.pagina>
