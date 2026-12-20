@if ($errors->any())<div class="mb-5 rounded-xl bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="space-y-6">
    <section>
        <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-4"><i data-lucide="building-2" class="size-4"></i> Identificación</h3>
        <div class="grid md:grid-cols-2 gap-4">
            <div class="md:col-span-2"><label class="block text-sm font-medium text-gray-700 mb-1">Nombre del cliente <span class="text-red-500">*</span></label><input type="text" name="nombre" value="{{ old('nombre', $cliente->nombre) }}" required placeholder="Ej. Empresa Industrial S. A." class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Persona de contacto</label><input type="text" name="contacto" value="{{ old('contacto', $cliente->contacto) }}" placeholder="Nombre completo" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Estado</label><label class="flex items-center gap-3 rounded-lg border border-gray-200 px-3 py-2.5 bg-gray-50"><input type="checkbox" name="activo" value="1" @checked(old('activo', $cliente->activo ?? true)) class="rounded text-azul-600 focus:ring-azul-600"><span class="text-sm text-gray-700">Cliente activo</span></label></div>
        </div>
    </section>

    <section>
        <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-4"><i data-lucide="contact" class="size-4"></i> Contacto</h3>
        <div class="grid md:grid-cols-2 gap-4">
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Teléfono</label><input type="text" name="telefono" value="{{ old('telefono', $cliente->telefono) }}" placeholder="Ej. 8888-8888" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Correo</label><input type="email" name="email" value="{{ old('email', $cliente->email) }}" placeholder="contacto@empresa.com" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
            <div class="md:col-span-2"><label class="block text-sm font-medium text-gray-700 mb-1">Dirección</label><input type="text" name="direccion" value="{{ old('direccion', $cliente->direccion) }}" placeholder="Dirección completa" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
        </div>
    </section>

    @php
        $extrasContacto = collect(old('contactos', $cliente->exists ? $cliente->contactos->where('es_principal', false)->values()->toArray() : []));
    @endphp
    <section>
        <div class="flex items-center justify-between gap-3 border-b pb-2 mb-4">
            <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="users-round" class="size-4"></i> Personas autorizadas para recibir</h3>
            <button type="button" id="agregarContactoCliente" class="inline-flex items-center gap-2 border border-gray-300 rounded-lg px-3 py-1.5 text-xs font-semibold hover:bg-gray-50"><i data-lucide="plus" class="size-3.5"></i> Agregar</button>
        </div>
        <p class="text-xs text-gray-500 mb-3">El contacto principal de arriba también queda autorizado para firmar entregas. Aquí puede registrar otras personas del mismo cliente.</p>
        <div id="contactosCliente" class="space-y-3">
            @foreach($extrasContacto as $i=>$c)
                <div class="grid md:grid-cols-[1.2fr_.8fr_.8fr_.8fr_auto] gap-2 items-end border rounded-lg p-3 bg-gray-50" data-contacto-row>
                    <input type="hidden" name="contactos[{{ $i }}][id]" value="{{ data_get($c,'id') }}">
                    <div><label class="block text-xs text-gray-500 mb-1">Nombre</label><input type="text" name="contactos[{{ $i }}][nombre]" value="{{ data_get($c,'nombre') }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                    <div><label class="block text-xs text-gray-500 mb-1">Cargo</label><input type="text" name="contactos[{{ $i }}][cargo]" value="{{ data_get($c,'cargo') }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                    <div><label class="block text-xs text-gray-500 mb-1">Teléfono</label><input type="text" name="contactos[{{ $i }}][telefono]" value="{{ data_get($c,'telefono') }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                    <div><label class="block text-xs text-gray-500 mb-1">Cumpleaños</label><input type="date" name="contactos[{{ $i }}][fecha_nacimiento]" value="{{ ($f = data_get($c,'fecha_nacimiento')) ? \Illuminate\Support\Carbon::parse($f)->format('Y-m-d') : '' }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                    <div class="flex gap-3 pb-2"><label class="text-xs flex items-center gap-1"><input type="checkbox" name="contactos[{{ $i }}][puede_recibir]" value="1" @checked(data_get($c,'puede_recibir',true)) class="rounded"> Recibe</label><label class="text-xs flex items-center gap-1"><input type="checkbox" name="contactos[{{ $i }}][activo]" value="1" @checked(data_get($c,'activo',true)) class="rounded"> Activo</label><button type="button" data-quitar-contacto class="text-red-500"><i data-lucide="trash-2" class="size-4"></i></button></div>
                </div>
            @endforeach
        </div>
        <template id="tplContactoCliente"><div class="grid md:grid-cols-[1.2fr_.8fr_.8fr_.8fr_auto] gap-2 items-end border rounded-lg p-3 bg-gray-50" data-contacto-row><div><label class="block text-xs text-gray-500 mb-1">Nombre</label><input type="text" name="contactos[__I__][nombre]" class="w-full rounded-lg border-gray-300 text-sm"></div><div><label class="block text-xs text-gray-500 mb-1">Cargo</label><input type="text" name="contactos[__I__][cargo]" class="w-full rounded-lg border-gray-300 text-sm"></div><div><label class="block text-xs text-gray-500 mb-1">Teléfono</label><input type="text" name="contactos[__I__][telefono]" class="w-full rounded-lg border-gray-300 text-sm"></div><div><label class="block text-xs text-gray-500 mb-1">Cumpleaños</label><input type="date" name="contactos[__I__][fecha_nacimiento]" class="w-full rounded-lg border-gray-300 text-sm"></div><div class="flex gap-3 pb-2"><label class="text-xs flex items-center gap-1"><input type="checkbox" name="contactos[__I__][puede_recibir]" value="1" checked class="rounded"> Recibe</label><label class="text-xs flex items-center gap-1"><input type="checkbox" name="contactos[__I__][activo]" value="1" checked class="rounded"> Activo</label><button type="button" data-quitar-contacto class="text-red-500"><i data-lucide="trash-2" class="size-4"></i></button></div></div></template>
    </section>

    <section>
        <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-4"><i data-lucide="notebook-pen" class="size-4"></i> Notas internas</h3>
        <textarea name="notas" rows="3" placeholder="Información útil para futuras operaciones…" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">{{ old('notas', $cliente->notas) }}</textarea>
    </section>
</div>

<div class="flex justify-end gap-3 mt-7 pt-5 border-t">
    <a href="{{ $cliente->exists ? route('reciclaje.clientes.show',$cliente) : route('reciclaje.clientes.index') }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a>
    <button class="inline-flex items-center gap-2 px-6 py-2.5 bg-azul-800 hover:bg-oro-500 text-white rounded-lg font-semibold"><i data-lucide="save" class="size-4"></i> Guardar cliente</button>
</div>

@push('scripts')
<script>(function(){let i={{ $extrasContacto->count() }};const box=document.getElementById('contactosCliente'),tpl=document.getElementById('tplContactoCliente');document.getElementById('agregarContactoCliente')?.addEventListener('click',()=>{box.insertAdjacentHTML('beforeend',tpl.innerHTML.replaceAll('__I__',String(i++)));if(window.lucide)lucide.createIcons();});box?.addEventListener('click',e=>{const b=e.target.closest('[data-quitar-contacto]');if(b)b.closest('[data-contacto-row]')?.remove();});})();</script>
@endpush
