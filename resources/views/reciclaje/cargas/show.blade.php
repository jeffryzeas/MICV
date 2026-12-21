@php
    $abierta = !$carga->estaFinalizada();
    $bloques = $carga->bloques;
    $ultimoBloque = $bloques->last();
    $bloqueElegido = (string) (old('bloque', session('carga_bloque', $ultimoBloque?->id ?? 'nuevo')));
    $productoElegido = (int) old('carga_producto_id', session('carga_producto', $carga->productos->count() === 1 ? $carga->productos->first()->id : 0));
    $ultimo = session('carga_ultimo') ? $bloques->flatMap->items->firstWhere('id', session('carga_ultimo')) : null;
    $totalPorProducto = $totales->keyBy(fn ($t) => mb_strtolower($t->nombre));
    $quien = fn ($u) => $u?->name ?? $u?->usuario ?? 'Sistema';
    $card = 'bg-white rounded-2xl ring-1 ring-gray-200';
    $paso = 'size-7 shrink-0 rounded-full bg-azul-800 text-white text-xs font-bold flex items-center justify-center';
@endphp
<x-reciclaje.pagina titulo="{{ $carga->titulo }}" activo="rec-cargas">
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <div class="flex items-center gap-3 min-w-0">
                <a href="{{ route('reciclaje.cargas.index') }}" class="size-10 rounded-xl border border-gray-200 bg-white hover:bg-gray-50 flex items-center justify-center text-gray-600 shrink-0" title="Volver a cargas"><i data-lucide="arrow-left" class="size-4"></i></a>
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-xl font-bold text-azul-950">{{ $carga->titulo }}</h2>
                        <span class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1 rounded-full {{ $abierta ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700' }}">
                            <i data-lucide="{{ $abierta ? 'clock-3' : 'circle-check' }}" class="size-3.5"></i> {{ $abierta ? 'En proceso' : 'Finalizada' }}
                        </span>
                    </div>
                    <p class="text-sm text-gray-500 mt-0.5"><span class="font-mono">{{ $carga->codigo }}</span> · {{ optional($carga->fecha)->format('d/m/Y') }}@if($carga->referencia) · {{ $carga->referencia }}@endif</p>
                </div>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <a href="{{ route('reciclaje.cargas.pdf', ['carga' => $carga, 'modo' => 'general']) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 border border-gray-300 bg-white hover:bg-gray-50 text-sm font-semibold px-3.5 py-2.5 rounded-lg"><i data-lucide="file-text" class="size-4"></i> PDF</a>
                @if($abierta)
                    <form action="{{ route('reciclaje.cargas.finalizar', $carga) }}" method="POST" data-confirm="¿Finalizar esta carga? Se bloquea la edición para proteger la auditoría.">@csrf
                        <button class="inline-flex items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold px-3.5 py-2.5 rounded-lg"><i data-lucide="lock-keyhole" class="size-4"></i> Finalizar carga</button>
                    </form>
                @else
                    <form action="{{ route('reciclaje.cargas.restaurar', $carga) }}" method="POST" data-confirm="¿Restaurar esta carga? Vuelve a ser editable y queda registrado.">@csrf
                        <button class="inline-flex items-center gap-2 bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold px-3.5 py-2.5 rounded-lg"><i data-lucide="rotate-ccw" class="size-4"></i> Restaurar</button>
                    </form>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto space-y-5">
        @if($errors->any())
            <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm"><b>No se pudo guardar:</b> {{ $errors->first() }}</div>
        @endif
        @unless($abierta)
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3 flex items-start gap-3 text-emerald-900 text-sm">
                <i data-lucide="shield-check" class="size-5 mt-0.5 shrink-0"></i>
                <div><b>Carga cerrada.</b> Solo se puede consultar. Para corregir algo, toque «Restaurar».</div>
            </div>
        @endunless

        {{-- Números del viaje --}}
        <section class="{{ $card }} px-4 md:px-5 py-4">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div><div class="text-[11px] uppercase tracking-wide text-gray-400 font-bold">Unidades cargadas</div><div class="text-3xl font-black text-emerald-700 mt-1">{{ number_format($totalUnidades) }}</div></div>
                <div><div class="text-[11px] uppercase tracking-wide text-gray-400 font-bold">Bloques</div><div class="text-3xl font-black text-azul-950 mt-1">{{ $bloques->count() }}</div></div>
                <div><div class="text-[11px] uppercase tracking-wide text-gray-400 font-bold">Productos</div><div class="text-3xl font-black text-azul-950 mt-1">{{ $carga->productos->count() }}</div></div>
                <div><div class="text-[11px] uppercase tracking-wide text-gray-400 font-bold">Bloque actual</div><div class="text-3xl font-black text-azul-950 mt-1">{{ $ultimoBloque ? str_pad((string) $ultimoBloque->numero, 2, '0', STR_PAD_LEFT) : '—' }}</div></div>
            </div>
        </section>

        <section class="grid xl:grid-cols-[minmax(0,1.6fr)_minmax(300px,.7fr)] gap-5 items-start">
            <div class="space-y-5">

                {{-- PASO 1 · Productos --}}
                <div class="{{ $card }} p-5 md:p-6" x-data="{nuevo: {{ $carga->productos->isEmpty() && $abierta ? 'true' : 'false' }}}">
                    <div class="flex items-start justify-between gap-3 flex-wrap">
                        <div class="flex items-start gap-2">
                            <span class="{{ $paso }}">1</span>
                            <div><h3 class="font-bold text-gray-950">Productos del viaje</h3><p class="text-sm text-gray-500">Lo que se va a cargar. Se agregan una sola vez.</p></div>
                        </div>
                        @if($abierta)<button type="button" @click="nuevo=!nuevo" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3.5 py-2 rounded-lg"><i data-lucide="plus" class="size-4"></i> Agregar producto</button>@endif
                    </div>

                    @if($abierta)
                        <form x-show="nuevo" x-cloak action="{{ route('reciclaje.cargas.productos.store', $carga) }}" method="POST" class="mt-4 grid sm:grid-cols-[1fr_1fr_auto] gap-3 items-end bg-gray-50 rounded-xl p-4 border border-gray-200">
                            @csrf
                            <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Nombre *</label><input name="nombre" required maxlength="180" placeholder="Ej. Estañón plástico 200 L" class="w-full"></div>
                            <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Descripción <span class="font-normal text-gray-400">(opcional)</span></label><input name="descripcion" maxlength="255" placeholder="Ej. Azul, tapa rosca" class="w-full"></div>
                            <button class="inline-flex justify-center items-center gap-2 bg-azul-800 hover:bg-azul-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="check" class="size-4"></i> Guardar</button>
                        </form>
                    @endif

                    <div class="mt-4 grid sm:grid-cols-2 lg:grid-cols-3 gap-2">
                        @forelse($carga->productos as $producto)
                            @php $tot = (int) ($totalPorProducto[mb_strtolower($producto->nombre)]->cantidad_total ?? 0); @endphp
                            <div class="rounded-xl border border-gray-200 px-3.5 py-2.5" @if($abierta) x-data="{edit:false}" @endif>
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0"><div class="font-semibold text-sm text-gray-950 break-words">{{ $producto->nombre }}</div><div class="text-xs text-gray-500 break-words">{{ $producto->descripcion ?: ' ' }}</div></div>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <span class="text-xl font-black {{ $tot ? 'text-azul-950' : 'text-gray-300' }}">{{ number_format($tot) }}</span>
                                        @if($abierta)<button type="button" @click="edit=!edit" class="p-1.5 rounded-lg text-gray-400 hover:text-azul-800 hover:bg-gray-50" title="Editar producto"><i data-lucide="pencil" class="size-3.5"></i></button>@endif
                                    </div>
                                </div>
                                @if($abierta)
                                    <div x-show="edit" x-cloak class="mt-3 pt-3 border-t border-gray-100 space-y-2">
                                        <form action="{{ route('reciclaje.cargas.productos.update', [$carga, $producto]) }}" method="POST" class="space-y-2">@csrf @method('PUT')
                                            <input name="nombre" value="{{ $producto->nombre }}" required maxlength="180" class="w-full" aria-label="Nombre">
                                            <input name="descripcion" value="{{ $producto->descripcion }}" maxlength="255" placeholder="Descripción" class="w-full" aria-label="Descripción">
                                            <button class="w-full bg-gray-900 text-white text-xs font-semibold px-3 py-2 rounded-lg">Guardar cambios</button>
                                        </form>
                                        <form action="{{ route('reciclaje.cargas.productos.destroy', [$carga, $producto]) }}" method="POST" data-confirm="¿Quitar «{{ $producto->nombre }}» de los productos? Lo que ya se cargó se conserva.">@csrf @method('DELETE')
                                            <button class="w-full text-xs font-semibold text-red-600 hover:text-red-800 py-1">Quitar producto</button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        @empty
                            <div class="sm:col-span-2 lg:col-span-3 rounded-xl border-2 border-dashed border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 flex items-start gap-2"><i data-lucide="info" class="size-4 mt-0.5 shrink-0"></i> Primero agregue los productos que se van a cargar (por ejemplo «Estañón plástico 200 L»).</div>
                        @endforelse
                    </div>
                </div>

                {{-- PASO 2 · Registrar --}}
                @if($abierta)
                    <div id="registrar" class="{{ $card }} p-5 md:p-6 ring-2 ring-azul-800/20 scroll-mt-4">
                        <div class="flex items-start gap-2">
                            <span class="{{ $paso }}">2</span>
                            <div><h3 class="font-bold text-gray-950">Registrar lo que se carga</h3><p class="text-sm text-gray-500">Elija el bloque, toque el producto, escriba la cantidad y «Registrar».</p></div>
                        </div>

                        @if($carga->productos->isEmpty())
                            <p class="mt-4 rounded-xl bg-gray-50 border border-gray-200 p-4 text-sm text-gray-500">Disponible cuando agregue al menos un producto en el paso 1.</p>
                        @else
                            <form action="{{ route('reciclaje.cargas.registrar', $carga) }}" method="POST" class="mt-4 space-y-4">
                                @csrf
                                <div>
                                    <label for="cgBloque" class="block text-xs font-bold text-azul-800 uppercase tracking-wide mb-1.5">Bloque de estiba</label>
                                    <select id="cgBloque" name="bloque" class="w-full sm:max-w-lg text-base font-semibold">
                                        @foreach($bloques as $b)
                                            <option value="{{ $b->id }}" @selected($bloqueElegido === (string) $b->id)>Bloque {{ str_pad((string) $b->numero, 2, '0', STR_PAD_LEFT) }}{{ $b->is($ultimoBloque) ? ' (actual)' : '' }} · {{ number_format($b->items->sum('cantidad')) }} unid.</option>
                                        @endforeach
                                        <option value="nuevo" @selected($bloqueElegido === 'nuevo' || $bloques->isEmpty())>➕ Nuevo bloque {{ str_pad((string) (($ultimoBloque?->numero ?? 0) + 1), 2, '0', STR_PAD_LEFT) }}</option>
                                    </select>
                                </div>

                                <fieldset>
                                    <legend class="block text-xs font-bold text-azul-800 uppercase tracking-wide mb-1.5">Producto</legend>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                                        @foreach($carga->productos as $producto)
                                            <label class="cursor-pointer">
                                                <input type="radio" name="carga_producto_id" value="{{ $producto->id }}" class="peer sr-only" required @checked($productoElegido === $producto->id)>
                                                <span class="flex items-center gap-2 rounded-xl border-2 border-gray-200 px-3.5 py-3 text-sm font-semibold text-gray-700 transition peer-checked:border-azul-800 peer-checked:bg-azul-50 peer-checked:text-azul-950 peer-focus-visible:ring-2 peer-focus-visible:ring-azul-800/40 hover:border-gray-300">
                                                    <i data-lucide="package" class="size-4 shrink-0 text-gray-400"></i><span class="break-words">{{ $producto->nombre }}</span>
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>

                                <div class="grid sm:grid-cols-[180px_1fr_auto] gap-3 items-end">
                                    <div><label for="cgCantidad" class="block text-xs font-bold text-azul-800 uppercase tracking-wide mb-1.5">Cantidad</label>
                                        <input id="cgCantidad" type="number" name="cantidad" min="1" max="1000000" required inputmode="numeric" placeholder="0" class="w-full text-2xl font-black text-center" autocomplete="off"></div>
                                    <div><label for="cgComentario" class="block text-xs font-bold text-azul-800 uppercase tracking-wide mb-1.5">Comentario <span class="font-normal normal-case text-gray-400">(opcional)</span></label>
                                        <input id="cgComentario" name="comentario" maxlength="255" placeholder="Ej. revisado, con tapa…" class="w-full"></div>
                                    <button class="inline-flex justify-center items-center gap-2 bg-azul-800 hover:bg-azul-950 text-white text-base font-bold px-6 py-3 rounded-xl"><i data-lucide="plus" class="size-5"></i> Registrar</button>
                                </div>
                            </form>

                            @if($ultimo)
                                <div class="mt-4 flex flex-wrap items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                                    <i data-lucide="circle-check" class="size-5 shrink-0"></i>
                                    <div class="flex-1 min-w-0">Registrado: <b>{{ number_format($ultimo->cantidad) }} × {{ $ultimo->nombre_producto }}</b> en <b>{{ $ultimo->bloque->titulo }}</b></div>
                                    <form action="{{ route('reciclaje.cargas.items.destroy', [$carga, $ultimo->bloque_id, $ultimo]) }}" method="POST">@csrf @method('DELETE')
                                        <button class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-300 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100"><i data-lucide="undo-2" class="size-3.5"></i> Deshacer</button>
                                    </form>
                                </div>
                            @endif
                        @endif
                    </div>
                @endif

                {{-- PASO 3 · Bloques --}}
                <div class="{{ $card }} p-5 md:p-6">
                    <div class="flex items-start justify-between gap-3 flex-wrap">
                        <div class="flex items-start gap-2">
                            <span class="{{ $paso }}">{{ $abierta ? 3 : 2 }}</span>
                            <div><h3 class="font-bold text-gray-950">Bloques de estiba</h3><p class="text-sm text-gray-500">Lo registrado, bloque por bloque. Toque un registro para corregirlo.</p></div>
                        </div>
                    </div>

                    <div class="mt-4 space-y-3">
                        @forelse($bloques->reverse() as $bloque)
                            @php $bt = (int) $bloque->items->sum('cantidad'); @endphp
                            <details class="group rounded-xl border border-gray-200 overflow-hidden" @if($bloque->is($ultimoBloque) || (string) $bloque->id === $bloqueElegido) open @endif>
                                <summary class="cursor-pointer list-none flex items-center justify-between gap-3 px-4 py-3 bg-gray-50 hover:bg-gray-100">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-azul-950 text-white text-sm font-black">{{ str_pad((string) $bloque->numero, 2, '0', STR_PAD_LEFT) }}</span>
                                        <div class="min-w-0"><div class="font-bold text-gray-950">{{ $bloque->titulo }}</div><div class="text-xs text-gray-500">{{ $bloque->items->count() }} registro(s) · {{ optional($bloque->created_at)->format('d/m h:i a') }}</div></div>
                                    </div>
                                    <div class="flex items-center gap-3 shrink-0"><span class="text-2xl font-black text-azul-950">{{ number_format($bt) }}</span><i data-lucide="chevron-down" class="size-4 text-gray-400 transition group-open:rotate-180"></i></div>
                                </summary>

                                <div class="divide-y divide-gray-100">
                                    @forelse($bloque->items as $item)
                                        <div class="px-4 py-2.5" @if($abierta) x-data="{edit:false}" @endif>
                                            <div class="flex items-center justify-between gap-3">
                                                <div class="min-w-0"><div class="text-sm font-semibold text-gray-900">{{ $item->nombre_producto }}</div>@if($item->comentario)<div class="text-xs text-gray-500 break-words">{{ $item->comentario }}</div>@endif</div>
                                                <div class="flex items-center gap-1 shrink-0">
                                                    <span class="text-xl font-black text-azul-950 tabular-nums">{{ number_format($item->cantidad) }}</span>
                                                    @if($abierta)<button type="button" @click="edit=!edit" class="p-1.5 rounded-lg text-gray-400 hover:text-azul-800 hover:bg-gray-50" title="Corregir"><i data-lucide="pencil" class="size-3.5"></i></button>@endif
                                                </div>
                                            </div>
                                            @if($abierta)
                                                <div x-show="edit" x-cloak class="mt-2 flex flex-wrap items-end gap-2 rounded-lg bg-gray-50 p-3">
                                                    <form action="{{ route('reciclaje.cargas.items.update', [$carga, $bloque, $item]) }}" method="POST" class="flex flex-1 flex-wrap items-end gap-2">@csrf @method('PUT')
                                                        <div class="w-28"><label class="block text-[11px] font-semibold text-gray-500 mb-1">Cantidad</label><input type="number" min="1" max="1000000" name="cantidad" value="{{ $item->cantidad }}" required class="w-full font-bold"></div>
                                                        <div class="flex-1 min-w-[160px]"><label class="block text-[11px] font-semibold text-gray-500 mb-1">Comentario</label><input name="comentario" value="{{ $item->comentario }}" maxlength="255" class="w-full"></div>
                                                        <button class="bg-gray-900 hover:bg-black text-white rounded-lg px-3 py-2.5 text-xs font-semibold">Guardar</button>
                                                    </form>
                                                    <form action="{{ route('reciclaje.cargas.items.destroy', [$carga, $bloque, $item]) }}" method="POST" data-confirm="¿Quitar este registro? Cambia el total cargado.">@csrf @method('DELETE')
                                                        <button class="rounded-lg px-3 py-2.5 text-xs font-semibold text-red-600 hover:bg-red-50">Quitar</button>
                                                    </form>
                                                </div>
                                            @endif
                                        </div>
                                    @empty
                                        <div class="px-4 py-4 text-center text-sm text-gray-400">Bloque vacío.</div>
                                    @endforelse

                                    @if($abierta)
                                        <div class="px-4 py-3 bg-white flex flex-wrap items-end gap-2">
                                            <form action="{{ route('reciclaje.cargas.bloques.update', [$carga, $bloque]) }}" method="POST" class="flex flex-1 items-end gap-2 min-w-[220px]">@csrf @method('PUT')
                                                <div class="flex-1"><label class="block text-[11px] font-semibold text-gray-500 mb-1">Observación del bloque</label><input name="observacion" value="{{ $bloque->observacion }}" maxlength="255" placeholder="Opcional" class="w-full"></div>
                                                <button class="border border-gray-300 hover:bg-gray-50 rounded-lg p-2.5" title="Guardar observación"><i data-lucide="save" class="size-4"></i></button>
                                            </form>
                                            <form action="{{ route('reciclaje.cargas.bloques.destroy', [$carga, $bloque]) }}" method="POST" data-confirm="¿Eliminar {{ $bloque->titulo }} y todo lo registrado en él?">@csrf @method('DELETE')
                                                <button class="rounded-lg px-3 py-2.5 text-xs font-semibold text-red-600 hover:bg-red-50"><i data-lucide="trash-2" class="size-3.5 inline"></i> Eliminar bloque</button>
                                            </form>
                                        </div>
                                    @elseif($bloque->observacion)
                                        <div class="px-4 py-2.5 text-xs text-gray-500"><b>Observación:</b> {{ $bloque->observacion }}</div>
                                    @endif
                                </div>
                            </details>
                        @empty
                            <div class="rounded-xl border-2 border-dashed border-gray-200 py-8 px-5 text-center text-sm text-gray-400">Todavía no hay bloques. Se crea solo al registrar el primer producto.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- Lateral: resultado, documentos, SMS, datos del viaje --}}
            <aside class="space-y-5 xl:sticky xl:top-4">
                <div class="{{ $card }} overflow-hidden">
                    <div class="px-5 py-4 bg-azul-950 text-white flex items-center justify-between">
                        <div><div class="text-xs uppercase tracking-wider text-white/60 font-semibold">Total del viaje</div><h3 class="font-bold mt-0.5">Productos cargados</h3></div>
                        <span class="text-3xl font-black">{{ number_format($totalUnidades) }}</span>
                    </div>
                    <div class="px-5 py-2">
                        @forelse($totales as $t)
                            <div class="flex items-center justify-between gap-4 border-b border-gray-100 last:border-0 py-2.5"><span class="text-sm font-semibold text-gray-800">{{ $t->nombre }}</span><span class="text-2xl font-black text-azul-950">{{ number_format((int) $t->cantidad_total) }}</span></div>
                        @empty
                            <div class="text-sm text-gray-400 text-center py-5">Aquí aparecen los totales al registrar.</div>
                        @endforelse
                    </div>
                </div>

                <div class="{{ $card }} p-4">
                    <div class="text-xs font-bold uppercase tracking-wide text-gray-400 mb-3">Documentos</div>
                    <div class="grid gap-2">
                        <a href="{{ route('reciclaje.cargas.pdf', ['carga' => $carga, 'modo' => 'resumen']) }}" target="_blank" rel="noopener" class="inline-flex items-center justify-between gap-2 border border-gray-200 hover:bg-gray-50 text-sm font-semibold px-3.5 py-2.5 rounded-lg"><span class="inline-flex items-center gap-2"><i data-lucide="file-text" class="size-4"></i> PDF productos cargados</span><i data-lucide="external-link" class="size-3.5 text-gray-400"></i></a>
                        <a href="{{ route('reciclaje.cargas.pdf', ['carga' => $carga, 'modo' => 'general']) }}" target="_blank" rel="noopener" class="inline-flex items-center justify-between gap-2 border border-azul-200 bg-azul-50 hover:bg-azul-100 text-azul-900 text-sm font-semibold px-3.5 py-2.5 rounded-lg"><span class="inline-flex items-center gap-2"><i data-lucide="clipboard-check" class="size-4"></i> PDF general con bloques</span><i data-lucide="external-link" class="size-3.5 text-azul-500"></i></a>
                    </div>
                </div>

                <div class="{{ $card }} overflow-hidden" x-data="{copiado:false}">
                    <div class="px-5 py-4 border-b border-gray-100 flex items-center gap-2"><i data-lucide="message-circle" class="size-4 text-azul-800"></i><h3 class="font-bold text-gray-950">Mensaje para WhatsApp / SMS</h3></div>
                    <div class="p-5">
                        <textarea id="smsCarga" readonly rows="{{ min(14, max(7, 5 + ($totales->count() * 2))) }}" class="w-full rounded-xl bg-gray-50 text-sm font-mono leading-relaxed">{{ $sms }}</textarea>
                        <div class="grid grid-cols-2 gap-2 mt-3">
                            <button type="button" @click="copiarTextoCarga(document.getElementById('smsCarga')).then(()=>{copiado=true; setTimeout(()=>copiado=false,1800)})" class="inline-flex justify-center items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2.5 rounded-lg"><i data-lucide="copy" class="size-4"></i><span x-text="copiado ? 'Copiado' : 'Copiar'"></span></button>
                            <a href="https://wa.me/?text={{ urlencode($sms) }}" target="_blank" rel="noopener" class="inline-flex justify-center items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold px-3 py-2.5 rounded-lg"><i data-lucide="send" class="size-4"></i> WhatsApp</a>
                        </div>
                    </div>
                </div>

                <details id="perfil-carga" class="group {{ $card }} overflow-hidden">
                    <summary class="cursor-pointer list-none px-5 py-4 flex items-center justify-between gap-3 hover:bg-gray-50/60"><span class="inline-flex items-center gap-2 text-sm font-bold text-gray-800"><i data-lucide="settings-2" class="size-4 text-azul-800"></i> Datos del viaje</span><i data-lucide="chevron-down" class="size-4 text-gray-400 transition group-open:rotate-180"></i></summary>
                    <div class="border-t border-gray-100 p-5">
                        @if($abierta)
                            <form action="{{ route('reciclaje.cargas.update', $carga) }}" method="POST" class="space-y-3">@csrf @method('PUT')
                                <div><label class="block text-xs font-semibold text-gray-600 mb-1">Título *</label><input name="titulo" value="{{ old('titulo', $carga->titulo) }}" required maxlength="180" class="w-full"></div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">Fecha *</label><input type="date" name="fecha" value="{{ old('fecha', optional($carga->fecha)->format('Y-m-d')) }}" required class="w-full"></div>
                                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">Referencia</label><input name="referencia" value="{{ old('referencia', $carga->referencia) }}" maxlength="180" placeholder="Placa, destino…" class="w-full"></div>
                                </div>
                                <div><label class="block text-xs font-semibold text-gray-600 mb-1">Observaciones</label><textarea name="observaciones" rows="2" maxlength="2000" class="w-full">{{ old('observaciones', $carga->observaciones) }}</textarea></div>
                                <button class="w-full inline-flex justify-center items-center gap-2 bg-gray-900 hover:bg-black text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="save" class="size-4"></i> Guardar datos</button>
                            </form>
                        @else
                            <dl class="space-y-2 text-sm">
                                <div><dt class="text-xs text-gray-500">Referencia</dt><dd class="font-semibold">{{ $carga->referencia ?: '—' }}</dd></div>
                                <div><dt class="text-xs text-gray-500">Observaciones</dt><dd>{{ $carga->observaciones ?: '—' }}</dd></div>
                            </dl>
                        @endif
                    </div>
                </details>

                <details class="group {{ $card }} overflow-hidden">
                    <summary class="cursor-pointer list-none px-5 py-4 flex items-center justify-between gap-3 hover:bg-gray-50/60"><span class="inline-flex items-center gap-2 text-sm font-bold text-gray-800"><i data-lucide="shield-check" class="size-4 text-azul-800"></i> Auditoría</span><i data-lucide="chevron-down" class="size-4 text-gray-400 transition group-open:rotate-180"></i></summary>
                    <div class="border-t border-gray-100 p-5 space-y-4">
                        <dl class="space-y-2 text-xs">
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Creada</dt><dd class="font-semibold text-right">{{ $quien($carga->creador) }} · {{ optional($carga->created_at)->format('d/m/Y H:i') }}</dd></div>
                            @if($carga->finalizado_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Finalizada</dt><dd class="font-semibold text-right">{{ $quien($carga->finalizador) }} · {{ $carga->finalizado_at->format('d/m/Y H:i') }}</dd></div>@endif
                            @if($carga->restaurado_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Restaurada</dt><dd class="font-semibold text-right">{{ $quien($carga->restaurador) }} · {{ $carga->restaurado_at->format('d/m/Y H:i') }}</dd></div>@endif
                        </dl>
                        @if(\App\Support\Reciclaje::esJefe())
                            <form action="{{ route('reciclaje.cargas.destroy', $carga) }}" method="POST" data-confirm="¿Eliminar completamente esta carga, con sus bloques y productos? No se puede deshacer.">@csrf @method('DELETE')
                                <button class="w-full inline-flex items-center justify-center gap-2 border border-red-300 bg-white hover:bg-red-50 text-red-700 text-sm font-semibold px-3.5 py-2.5 rounded-lg"><i data-lucide="trash-2" class="size-4"></i> Eliminar carga completa</button>
                            </form>
                        @endif
                    </div>
                </details>
            </aside>
        </section>
    </div>

<script>
window.copiarTextoCarga = async function (campo) {
    var texto = campo ? campo.value : '';
    if (navigator.clipboard && window.isSecureContext) {
        try { await navigator.clipboard.writeText(texto); return true; } catch (e) {}
    }
    if (!campo) return false;
    campo.focus(); campo.select(); campo.setSelectionRange(0, campo.value.length);
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    window.getSelection && window.getSelection().removeAllRanges();
    return ok;
};
// Después de registrar: queda listo para el siguiente (cursor en «Cantidad»).
@if(session('carga_ultimo'))
document.addEventListener('DOMContentLoaded', function () {
    var c = document.getElementById('cgCantidad');
    if (c) { document.getElementById('registrar').scrollIntoView({ block: 'start' }); c.focus({ preventScroll: true }); }
});
@endif
</script>
</x-reciclaje.pagina>
