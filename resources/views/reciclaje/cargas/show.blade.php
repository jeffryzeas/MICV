<x-reciclaje.pagina titulo="{{ $carga->titulo }}" activo="rec-cargas">
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <div class="flex items-center gap-3 min-w-0">
                <a href="{{ route('reciclaje.cargas.index') }}" class="size-10 rounded-xl border border-gray-200 bg-white hover:bg-gray-50 flex items-center justify-center text-gray-600 shrink-0" title="Volver">
                    <i data-lucide="arrow-left" class="size-4"></i>
                </a>
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-xl font-bold text-azul-950 truncate">{{ $carga->titulo }}</h2>
                        <span class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1 rounded-full {{ $carga->estaFinalizada() ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                            <i data-lucide="{{ $carga->estaFinalizada() ? 'circle-check' : 'clock-3' }}" class="size-3.5"></i>
                            {{ $carga->estaFinalizada() ? 'Finalizada' : 'En proceso' }}
                        </span>
                    </div>
                    <p class="text-sm text-gray-500 mt-0.5"><span class="font-mono">{{ $carga->codigo }}</span> · {{ optional($carga->fecha)->format('d/m/Y') }}</p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <a href="#perfil-carga" onclick="setTimeout(()=>{const d=document.getElementById('perfil-carga'); if(d) d.open=true},0)" class="inline-flex items-center gap-2 border border-gray-300 bg-white hover:bg-gray-50 text-sm font-semibold px-3.5 py-2.5 rounded-lg">
                    <i data-lucide="settings-2" class="size-4"></i> Perfil
                </a>
                @if($carga->estaFinalizada())
                    <form action="{{ route('reciclaje.cargas.restaurar', $carga) }}" method="POST" data-confirm="¿Restaurar esta carga? Volverá a estar editable y la acción quedará registrada.">
                        @csrf
                        <button class="inline-flex items-center gap-2 bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold px-3.5 py-2.5 rounded-lg"><i data-lucide="rotate-ccw" class="size-4"></i> Restaurar</button>
                    </form>
                @else
                    <form action="{{ route('reciclaje.cargas.finalizar', $carga) }}" method="POST" data-confirm="¿Finalizar esta carga? Se bloqueará la edición para proteger la auditoría.">
                        @csrf
                        <button class="inline-flex items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold px-3.5 py-2.5 rounded-lg"><i data-lucide="lock-keyhole" class="size-4"></i> Finalizar carga</button>
                    </form>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto space-y-5">
        @if ($errors->any())
            <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm">
                <div class="font-semibold mb-1">No se pudo completar la acción:</div>
                <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        @if($carga->estaFinalizada())
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3 flex items-start gap-3 text-emerald-900">
                <i data-lucide="shield-check" class="size-5 mt-0.5 shrink-0"></i>
                <div class="text-sm"><strong>Carga cerrada para auditoría.</strong> La vista queda en modo consulta. Para corregir registros primero tenés que restaurarla.</div>
            </div>
        @endif

        <section class="bg-white rounded-2xl ring-1 ring-gray-200 px-4 md:px-5 py-4">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 divide-x-0 lg:divide-x divide-gray-100">
                <div><div class="text-[11px] uppercase tracking-wide text-gray-400 font-bold">Bloques</div><div class="text-2xl font-black text-azul-950 mt-1">{{ $carga->bloques->count() }}</div></div>
                <div class="lg:pl-4"><div class="text-[11px] uppercase tracking-wide text-gray-400 font-bold">Productos del viaje</div><div class="text-2xl font-black text-azul-950 mt-1">{{ $carga->productos->count() }}</div></div>
                <div class="lg:pl-4"><div class="text-[11px] uppercase tracking-wide text-gray-400 font-bold">Unidades cargadas</div><div class="text-2xl font-black text-emerald-700 mt-1">{{ $totalUnidades }}</div></div>
                <div class="lg:pl-4"><div class="text-[11px] uppercase tracking-wide text-gray-400 font-bold">Estado</div><div class="text-base font-black mt-1 {{ $carga->estaFinalizada() ? 'text-emerald-700' : 'text-amber-700' }}">{{ $carga->estaFinalizada() ? 'FINALIZADA' : 'EN PROCESO' }}</div></div>
            </div>
        </section>

        <section class="grid xl:grid-cols-[minmax(0,1.55fr)_minmax(320px,.65fr)] gap-5 items-start">
            <div class="space-y-5">
                <div class="bg-white rounded-2xl ring-1 ring-gray-200 overflow-hidden">
                    <div class="px-5 md:px-6 py-5 border-b border-gray-100 flex items-center justify-between gap-4 flex-wrap">
                        <div>
                            <div class="flex items-center gap-2"><span class="size-7 rounded-full bg-azul-800 text-white text-xs font-bold flex items-center justify-center">1</span><h3 class="font-bold text-gray-950">Registro por bloques</h3></div>
                            <p class="text-sm text-gray-500 mt-1 ml-9">Esta es la zona principal de trabajo. Registrá aquí lo que se va cargando.</p>
                        </div>
                        @if(!$carga->estaFinalizada())
                            <form action="{{ route('reciclaje.cargas.bloques.store', $carga) }}" method="POST">@csrf<button class="inline-flex items-center gap-2 bg-oro-500 hover:bg-oro-600 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="layers-3" class="size-4"></i> Nuevo bloque</button></form>
                        @endif
                    </div>

                    <div class="p-5 md:p-6 space-y-4">
                        @forelse($carga->bloques as $bloque)
                            @php($bloqueTotal = (int) $bloque->items->sum('cantidad'))
                            <article class="rounded-2xl border border-gray-200 overflow-hidden">
                                <header class="bg-gray-950 text-white px-4 md:px-5 py-3.5 flex items-center justify-between gap-3 flex-wrap">
                                    <div>
                                        <div class="font-bold">{{ $bloque->titulo }}</div>
                                        <div class="text-[11px] text-white/55 mt-0.5">{{ $bloque->items->count() }} registro(s) · {{ $bloqueTotal }} unidad(es)</div>
                                    </div>
                                    <span class="text-[11px] text-white/50">{{ optional($bloque->created_at)->format('d/m/Y H:i') }}</span>
                                </header>

                                <div class="p-4 md:p-5 space-y-3">
                                    <div class="space-y-2">
                                        @forelse($bloque->items as $item)
                                            <div class="rounded-xl border border-gray-200 px-3.5 py-3" @if(!$carga->estaFinalizada()) x-data="{edit:false}" @endif>
                                                <div class="flex items-center justify-between gap-4">
                                                    <div class="min-w-0">
                                                        <div class="font-semibold text-sm text-gray-950">{{ $item->nombre_producto }}</div>
                                                        @if($item->comentario)<div class="text-xs text-gray-500 mt-1 break-words">{{ $item->comentario }}</div>@endif
                                                    </div>
                                                    <div class="flex items-center gap-3 shrink-0">
                                                        <span class="text-2xl font-black text-azul-950">{{ $item->cantidad }}</span>
                                                        @if(!$carga->estaFinalizada())
                                                            <button type="button" @click="edit=!edit" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-500 hover:text-azul-800 px-2 py-1.5 rounded-lg hover:bg-gray-50"><i data-lucide="pencil" class="size-3.5"></i> Editar</button>
                                                        @endif
                                                    </div>
                                                </div>

                                                @if(!$carga->estaFinalizada())
                                                    <div x-show="edit" x-cloak class="mt-3 pt-3 border-t border-gray-100">
                                                        <form action="{{ route('reciclaje.cargas.items.update', [$carga,$bloque,$item]) }}" method="POST" class="grid md:grid-cols-[120px_minmax(180px,1fr)_auto] gap-2 items-end">
                                                            @csrf @method('PUT')
                                                            <div><label class="block text-[11px] font-semibold text-gray-500 mb-1">Cantidad</label><input type="number" min="1" max="1000000" name="cantidad" value="{{ $item->cantidad }}" required class="w-full rounded-lg border-gray-300 text-sm font-bold"></div>
                                                            <div><label class="block text-[11px] font-semibold text-gray-500 mb-1">Comentario</label><input name="comentario" value="{{ $item->comentario }}" maxlength="255" placeholder="Opcional" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                                            <button class="inline-flex justify-center items-center gap-1.5 bg-gray-900 hover:bg-black text-white rounded-lg px-3 py-2.5 text-xs font-semibold"><i data-lucide="save" class="size-4"></i> Guardar</button>
                                                        </form>
                                                        <div class="mt-3 flex items-center justify-between gap-3">
                                                            <button type="button" @click="edit=false" class="text-xs font-semibold text-gray-500 hover:text-gray-800">Cerrar edición</button>
                                                            <form action="{{ route('reciclaje.cargas.items.destroy', [$carga,$bloque,$item]) }}" method="POST" data-confirm="¿Quitar este registro del bloque? Esta acción modifica el total cargado.">@csrf @method('DELETE')<button class="text-xs font-semibold text-red-600 hover:text-red-800 inline-flex items-center gap-1"><i data-lucide="trash-2" class="size-3.5"></i> Eliminar registro</button></form>
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                        @empty
                                            <div class="rounded-xl border border-dashed border-gray-300 p-4 text-center text-sm text-gray-400">Este bloque todavía está vacío.</div>
                                        @endforelse
                                    </div>

                                    @if(!$carga->estaFinalizada())
                                        @if($carga->productos->isNotEmpty())
                                            <form action="{{ route('reciclaje.cargas.items.store', [$carga,$bloque]) }}" method="POST" class="grid md:grid-cols-[minmax(180px,1fr)_120px_minmax(180px,1fr)_auto] gap-2 items-end bg-azul-50/60 border border-azul-100 rounded-xl p-3.5">
                                                @csrf
                                                <div><label class="block text-[11px] font-bold text-azul-800 mb-1">Producto</label><select name="carga_producto_id" required class="w-full rounded-lg border-gray-300 text-sm"><option value="">Seleccione...</option>@foreach($carga->productos as $producto)<option value="{{ $producto->id }}">{{ $producto->nombre }}</option>@endforeach</select></div>
                                                <div><label class="block text-[11px] font-bold text-azul-800 mb-1">Cantidad</label><input type="number" name="cantidad" min="1" max="1000000" required placeholder="0" class="w-full rounded-lg border-gray-300 text-sm font-bold"></div>
                                                <div><label class="block text-[11px] font-bold text-azul-800 mb-1">Comentario</label><input name="comentario" maxlength="255" placeholder="Opcional" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                                <button class="inline-flex justify-center items-center gap-1.5 bg-azul-800 hover:bg-azul-700 text-white text-sm font-semibold px-3 py-2.5 rounded-lg"><i data-lucide="plus" class="size-4"></i> Registrar</button>
                                            </form>
                                        @else
                                            <div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3 text-sm flex items-start gap-2"><i data-lucide="info" class="size-4 mt-0.5 shrink-0"></i><div>Primero definí los productos del viaje en <a href="#productos-carga" onclick="setTimeout(()=>{const d=document.getElementById('productos-carga'); if(d) d.open=true},0)" class="font-bold underline">Administrar productos</a>.</div></div>
                                        @endif

                                        <details class="group border-t border-gray-100 pt-3">
                                            <summary class="cursor-pointer list-none flex items-center justify-between gap-3 text-xs font-semibold text-gray-500 hover:text-gray-800">
                                                <span class="inline-flex items-center gap-1.5"><i data-lucide="more-horizontal" class="size-4"></i> Opciones del bloque</span>
                                                <i data-lucide="chevron-down" class="size-4 transition group-open:rotate-180"></i>
                                            </summary>
                                            <div class="mt-3 grid gap-3">
                                                <form action="{{ route('reciclaje.cargas.bloques.update', [$carga,$bloque]) }}" method="POST" class="flex gap-2 items-end">
                                                    @csrf @method('PUT')
                                                    <div class="flex-1"><label class="block text-[11px] font-semibold text-gray-500 mb-1">Observación del bloque</label><input name="observacion" value="{{ $bloque->observacion }}" maxlength="255" placeholder="Opcional" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                                    <button class="border border-gray-300 hover:bg-gray-50 rounded-lg p-2.5" title="Guardar observación"><i data-lucide="save" class="size-4"></i></button>
                                                </form>
                                                <div class="flex justify-end"><form action="{{ route('reciclaje.cargas.bloques.destroy', [$carga,$bloque]) }}" method="POST" data-confirm="¿Eliminar {{ $bloque->titulo }} y todos sus registros? Esta acción cambia los totales y no debe hacerse por accidente.">@csrf @method('DELETE')<button class="inline-flex items-center gap-1.5 text-xs font-semibold text-red-600 hover:text-red-800"><i data-lucide="trash-2" class="size-3.5"></i> Eliminar bloque</button></form></div>
                                            </div>
                                        </details>
                                    @elseif($bloque->observacion)
                                        <div class="text-xs text-gray-500 border-t border-gray-100 pt-3"><strong>Observación:</strong> {{ $bloque->observacion }}</div>
                                    @endif
                                </div>
                            </article>
                        @empty
                            <div class="rounded-2xl border-2 border-dashed border-gray-200 py-12 px-5 text-center">
                                <div class="size-12 rounded-full bg-gray-100 text-gray-400 flex items-center justify-center mx-auto"><i data-lucide="layers-3" class="size-5"></i></div>
                                <p class="font-semibold text-gray-700 mt-3">Todavía no hay bloques de estiba.</p>
                                <p class="text-sm text-gray-400 mt-1">Creá el primer bloque cuando empiece la carga.</p>
                                @if(!$carga->estaFinalizada())<form action="{{ route('reciclaje.cargas.bloques.store', $carga) }}" method="POST" class="mt-4">@csrf<button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-azul-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="plus" class="size-4"></i> Crear primer bloque</button></form>@endif
                            </div>
                        @endforelse
                    </div>
                </div>

                <details id="productos-carga" class="group bg-white rounded-2xl ring-1 ring-gray-200 overflow-hidden">
                    <summary class="cursor-pointer list-none px-5 md:px-6 py-5 flex items-center justify-between gap-4 hover:bg-gray-50/60">
                        <div>
                            <div class="text-xs font-bold text-azul-700 uppercase tracking-wide">Configuración del viaje</div>
                            <h3 class="font-bold text-gray-950 mt-1">Administrar productos <span class="text-gray-400 font-semibold">({{ $carga->productos->count() }})</span></h3>
                            <p class="text-xs text-gray-500 mt-1">Abrí esta sección solo cuando necesités crear, editar o eliminar productos.</p>
                        </div>
                        <i data-lucide="chevron-down" class="size-5 text-gray-400 transition group-open:rotate-180"></i>
                    </summary>
                    <div class="border-t border-gray-100 p-5 md:p-6 space-y-4">
                        @if(!$carga->estaFinalizada())
                            <form action="{{ route('reciclaje.cargas.productos.store', $carga) }}" method="POST" class="grid md:grid-cols-[1fr_1fr_auto] gap-3 items-end bg-gray-50 rounded-xl p-4 border border-gray-200">
                                @csrf
                                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Nombre del producto *</label><input name="nombre" required maxlength="180" placeholder="Ej. Estañones" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Descripción <span class="font-normal text-gray-400">(opcional)</span></label><input name="descripcion" maxlength="255" placeholder="Ej. 55 galones" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                <button class="inline-flex justify-center items-center gap-2 bg-azul-800 hover:bg-azul-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="plus" class="size-4"></i> Agregar</button>
                            </form>
                        @endif

                        <div class="space-y-2">
                            @forelse($carga->productos as $producto)
                                <div class="rounded-xl border border-gray-200 p-3" @if(!$carga->estaFinalizada()) x-data="{edit:false}" @endif>
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="min-w-0"><div class="font-semibold text-sm text-gray-950">{{ $producto->nombre }}</div>@if($producto->descripcion)<div class="text-xs text-gray-500 mt-0.5">{{ $producto->descripcion }}</div>@endif</div>
                                        @if(!$carga->estaFinalizada())<button type="button" @click="edit=!edit" class="text-xs font-semibold text-gray-500 hover:text-azul-800 inline-flex items-center gap-1"><i data-lucide="pencil" class="size-3.5"></i> Editar</button>@endif
                                    </div>
                                    @if(!$carga->estaFinalizada())
                                        <div x-show="edit" x-cloak class="mt-3 pt-3 border-t border-gray-100">
                                            <form action="{{ route('reciclaje.cargas.productos.update', [$carga,$producto]) }}" method="POST" class="grid md:grid-cols-[1fr_1fr_auto] gap-2 items-end">
                                                @csrf @method('PUT')
                                                <div><label class="block text-[11px] font-semibold text-gray-500 mb-1">Nombre</label><input name="nombre" value="{{ $producto->nombre }}" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                                                <div><label class="block text-[11px] font-semibold text-gray-500 mb-1">Descripción</label><input name="descripcion" value="{{ $producto->descripcion }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                                <button class="bg-gray-900 text-white text-xs font-semibold px-3 py-2.5 rounded-lg">Guardar</button>
                                            </form>
                                            <div class="mt-3 flex items-center justify-between"><button type="button" @click="edit=false" class="text-xs font-semibold text-gray-500">Cerrar edición</button><form action="{{ route('reciclaje.cargas.productos.destroy', [$carga,$producto]) }}" method="POST" data-confirm="¿Eliminar este producto del catálogo? Los registros ya cargados se conservarán para auditoría.">@csrf @method('DELETE')<button class="text-xs font-semibold text-red-600 hover:text-red-800 inline-flex items-center gap-1"><i data-lucide="trash-2" class="size-3.5"></i> Eliminar producto</button></form></div>
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <div class="rounded-xl border border-dashed border-gray-300 p-5 text-center text-sm text-gray-500">Todavía no hay productos definidos para este viaje.</div>
                            @endforelse
                        </div>
                    </div>
                </details>

                <details id="perfil-carga" class="group bg-white rounded-2xl ring-1 ring-gray-200 overflow-hidden">
                    <summary class="cursor-pointer list-none px-5 md:px-6 py-5 flex items-center justify-between gap-4 hover:bg-gray-50/60">
                        <div>
                            <div class="text-xs font-bold text-gray-500 uppercase tracking-wide">Perfil de la carga</div>
                            <h3 class="font-bold text-gray-950 mt-1">Información general y edición</h3>
                            <p class="text-xs text-gray-500 mt-1">Título, fecha, referencia y observaciones quedan ocultos mientras trabajás.</p>
                        </div>
                        <i data-lucide="chevron-down" class="size-5 text-gray-400 transition group-open:rotate-180"></i>
                    </summary>
                    <div class="border-t border-gray-100 p-5 md:p-6">
                        @if(!$carga->estaFinalizada())
                            <form action="{{ route('reciclaje.cargas.update', $carga) }}" method="POST" class="grid md:grid-cols-2 gap-4">
                                @csrf @method('PUT')
                                <div class="md:col-span-2"><label class="block text-xs font-semibold text-gray-600 mb-1.5">Título *</label><input name="titulo" value="{{ old('titulo', $carga->titulo) }}" required maxlength="180" class="w-full rounded-lg border-gray-300 text-sm"></div>
                                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Fecha *</label><input type="date" name="fecha" value="{{ old('fecha', optional($carga->fecha)->format('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Referencia</label><input name="referencia" value="{{ old('referencia', $carga->referencia) }}" maxlength="180" class="w-full rounded-lg border-gray-300 text-sm" placeholder="Placa, destino, viaje..."></div>
                                <div class="md:col-span-2"><label class="block text-xs font-semibold text-gray-600 mb-1.5">Observaciones generales</label><textarea name="observaciones" rows="2" maxlength="2000" class="w-full rounded-lg border-gray-300 text-sm">{{ old('observaciones', $carga->observaciones) }}</textarea></div>
                                <div class="md:col-span-2 flex justify-end"><button class="inline-flex items-center gap-2 bg-gray-900 hover:bg-black text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="save" class="size-4"></i> Guardar perfil</button></div>
                            </form>
                        @else
                            <dl class="grid md:grid-cols-2 gap-4 text-sm">
                                <div><dt class="text-xs font-semibold text-gray-500">Título</dt><dd class="font-semibold text-gray-950 mt-1">{{ $carga->titulo }}</dd></div>
                                <div><dt class="text-xs font-semibold text-gray-500">Fecha</dt><dd class="font-semibold text-gray-950 mt-1">{{ optional($carga->fecha)->format('d/m/Y') }}</dd></div>
                                <div><dt class="text-xs font-semibold text-gray-500">Referencia</dt><dd class="font-semibold text-gray-950 mt-1">{{ $carga->referencia ?: '—' }}</dd></div>
                                <div><dt class="text-xs font-semibold text-gray-500">Observaciones</dt><dd class="text-gray-700 mt-1">{{ $carga->observaciones ?: '—' }}</dd></div>
                            </dl>
                        @endif
                    </div>
                </details>
            </div>

            <aside class="space-y-5 xl:sticky xl:top-4">
                <div class="bg-white rounded-2xl ring-1 ring-gray-200 overflow-hidden">
                    <div class="px-5 py-4 bg-azul-950 text-white">
                        <div class="text-xs uppercase tracking-wider text-white/60 font-semibold">Resultado del viaje</div>
                        <h3 class="font-bold mt-1">Productos cargados</h3>
                    </div>
                    <div class="p-5 space-y-1">
                        @forelse($totales as $producto)
                            <div class="flex items-center justify-between gap-4 border-b border-gray-100 last:border-0 py-2.5"><span class="text-sm font-semibold text-gray-800">{{ $producto->nombre }}</span><span class="text-2xl font-black text-azul-950">{{ (int) $producto->cantidad_total }}</span></div>
                        @empty
                            <div class="text-sm text-gray-400 text-center py-5">Los totales aparecerán conforme registres productos.</div>
                        @endforelse
                    </div>
                </div>

                <div class="bg-white rounded-2xl ring-1 ring-gray-200 p-4">
                    <div class="text-xs font-bold uppercase tracking-wide text-gray-400 mb-3">Documentos</div>
                    <div class="grid gap-2">
                        <a href="{{ route('reciclaje.cargas.pdf', ['carga'=>$carga, 'modo'=>'resumen']) }}" target="_blank" class="inline-flex items-center justify-between gap-2 border border-gray-200 hover:bg-gray-50 text-sm font-semibold px-3.5 py-2.5 rounded-lg"><span class="inline-flex items-center gap-2"><i data-lucide="file-text" class="size-4"></i> PDF productos cargados</span><i data-lucide="external-link" class="size-3.5 text-gray-400"></i></a>
                        <a href="{{ route('reciclaje.cargas.pdf', ['carga'=>$carga, 'modo'=>'general']) }}" target="_blank" class="inline-flex items-center justify-between gap-2 border border-azul-200 bg-azul-50 hover:bg-azul-100 text-azul-900 text-sm font-semibold px-3.5 py-2.5 rounded-lg"><span class="inline-flex items-center gap-2"><i data-lucide="clipboard-check" class="size-4"></i> PDF general auditoría</span><i data-lucide="external-link" class="size-3.5 text-azul-500"></i></a>
                    </div>
                </div>

                <div id="sms-final" class="bg-white rounded-2xl ring-1 ring-gray-200 overflow-hidden scroll-mt-5" x-data="{copiado:false}">
                    <div class="px-5 py-4 border-b border-gray-100"><div class="flex items-center gap-2"><i data-lucide="message-circle" class="size-4 text-azul-800"></i><h3 class="font-bold text-gray-950">SMS final</h3></div><p class="text-xs text-gray-500 mt-1">Solo los productos totales cargados.</p></div>
                    <div class="p-5"><textarea id="smsCarga" readonly rows="{{ max(7, 5 + ($totales->count() * 2)) }}" class="w-full rounded-xl border-gray-300 bg-gray-50 text-sm font-mono leading-relaxed">{{ $sms }}</textarea><div class="grid grid-cols-2 gap-2 mt-3"><button type="button" @click="copiarTextoCarga(document.getElementById('smsCarga')).then(()=>{copiado=true; setTimeout(()=>copiado=false,1800)})" class="inline-flex justify-center items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2.5 rounded-lg"><i data-lucide="copy" class="size-4"></i><span x-text="copiado ? 'Copiado' : 'Copiar SMS'"></span></button><a href="https://wa.me/?text={{ urlencode($sms) }}" target="_blank" rel="noopener" class="inline-flex justify-center items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold px-3 py-2.5 rounded-lg"><i data-lucide="send" class="size-4"></i> WhatsApp</a></div></div>
                </div>

                <details class="group bg-white rounded-2xl ring-1 ring-gray-200 overflow-hidden">
                    <summary class="cursor-pointer list-none px-5 py-4 flex items-center justify-between gap-3 hover:bg-gray-50/60"><span class="inline-flex items-center gap-2 text-sm font-bold text-gray-800"><i data-lucide="shield-check" class="size-4 text-azul-800"></i> Auditoría y administración</span><i data-lucide="chevron-down" class="size-4 text-gray-400 transition group-open:rotate-180"></i></summary>
                    <div class="border-t border-gray-100 p-5 space-y-5">
                        <dl class="space-y-3 text-xs">
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Creada por</dt><dd class="font-semibold text-right">{{ $carga->creador?->name ?? $carga->creador?->username ?? 'Sistema' }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Creación</dt><dd class="font-semibold text-right">{{ optional($carga->created_at)->format('d/m/Y H:i') }}</dd></div>
                            @if($carga->finalizado_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Última finalización</dt><dd class="font-semibold text-right">{{ optional($carga->finalizado_at)->format('d/m/Y H:i') }}</dd></div>@endif
                            @if($carga->finalizador)<div class="flex justify-between gap-3"><dt class="text-gray-500">Finalizada por</dt><dd class="font-semibold text-right">{{ $carga->finalizador->name ?? $carga->finalizador->username }}</dd></div>@endif
                            @if($carga->restaurado_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Última restauración</dt><dd class="font-semibold text-right">{{ optional($carga->restaurado_at)->format('d/m/Y H:i') }}</dd></div>@endif
                        </dl>

                        @if(\App\Support\Reciclaje::esJefe())
                        <div class="border-t border-red-100 pt-4" x-data="{danger:false}">
                            <button type="button" @click="danger=!danger" class="w-full inline-flex items-center justify-between gap-2 text-xs font-semibold text-gray-500 hover:text-red-700"><span class="inline-flex items-center gap-1.5"><i data-lucide="shield-alert" class="size-4"></i> Acciones delicadas</span><i data-lucide="chevron-down" class="size-4" :class="danger ? 'rotate-180' : ''"></i></button>
                            <div x-show="danger" x-cloak class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3">
                                <p class="text-xs text-red-700 mb-3">Estas acciones están ocultas para evitar borrados accidentales durante el trabajo.</p>
                                <form action="{{ route('reciclaje.cargas.destroy', $carga) }}" method="POST" data-confirm="¿Eliminar completamente esta carga? Se eliminarán sus bloques, productos y registros asociados. Esta acción no se puede deshacer.">@csrf @method('DELETE')<button class="w-full inline-flex items-center justify-center gap-2 border border-red-300 bg-white hover:bg-red-100 text-red-700 text-sm font-semibold px-3.5 py-2.5 rounded-lg"><i data-lucide="trash-2" class="size-4"></i> Eliminar carga completa</button></form>
                            </div>
                        </div>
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
</script>
</x-reciclaje.pagina>
