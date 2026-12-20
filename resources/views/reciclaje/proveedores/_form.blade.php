@if ($errors->any())<div class="mb-5 rounded-xl bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="space-y-6">
    <section>
        <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-4"><i data-lucide="badge-check" class="size-4"></i> Identificación</h3>
        <div class="grid md:grid-cols-2 gap-4">
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Nombre <span class="text-red-500">*</span></label><input type="text" name="nombre" value="{{ old('nombre', $proveedor->nombre) }}" required placeholder="Nombre o razón social" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Cédula / Identificación</label><input type="text" name="cedula" value="{{ old('cedula', $proveedor->cedula) }}" placeholder="Ej. 3-0456-0789" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Tipo de proveedor</label><select name="tipo" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"><option value="">Sin clasificar</option>@foreach(\App\Models\Reciclaje\Proveedor::tipos() as $k=>$v)<option value="{{ $k }}" @selected(old('tipo',$proveedor->tipo)===$k)>{{ $v }}</option>@endforeach</select></div>
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Estado</label><label class="flex items-center gap-3 rounded-lg border border-gray-200 px-3 py-2.5 bg-gray-50"><input type="checkbox" name="activo" value="1" @checked(old('activo',$proveedor->activo ?? true)) class="rounded text-azul-600 focus:ring-azul-600"><span class="text-sm text-gray-700">Proveedor activo</span></label></div>
        </div>
    </section>

    <section>
        <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-4"><i data-lucide="contact" class="size-4"></i> Contacto</h3>
        <div class="grid md:grid-cols-2 gap-4">
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Teléfono</label><input type="text" name="telefono" value="{{ old('telefono',$proveedor->telefono) }}" placeholder="Ej. 8888-8888" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Correo</label><input type="email" name="email" value="{{ old('email',$proveedor->email) }}" placeholder="contacto@proveedor.com" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
            <div class="md:col-span-2"><label class="block text-sm font-medium text-gray-700 mb-1">Dirección</label><input type="text" name="direccion" value="{{ old('direccion',$proveedor->direccion) }}" placeholder="Dirección completa" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
        </div>
    </section>

    <section>
        <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-4"><i data-lucide="notebook-pen" class="size-4"></i> Notas internas</h3>
        <textarea name="notas" rows="3" placeholder="Condiciones, observaciones o información útil…" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">{{ old('notas',$proveedor->notas) }}</textarea>
    </section>
</div>

<div class="flex justify-end gap-3 mt-7 pt-5 border-t">
    <a href="{{ $proveedor->exists ? route('reciclaje.proveedores.show',$proveedor) : route('reciclaje.proveedores.index') }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a>
    <button class="inline-flex items-center gap-2 px-6 py-2.5 bg-azul-800 hover:bg-oro-500 text-white rounded-lg font-semibold"><i data-lucide="save" class="size-4"></i> Guardar proveedor</button>
</div>
