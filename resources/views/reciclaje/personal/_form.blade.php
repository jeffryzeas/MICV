@if ($errors->any())
    <div class="mb-5 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm">
        <div class="font-semibold mb-1">Revise los datos:</div>
        <ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

@php $cargosActuales = old('puestos', $persona->cargos()); @endphp
<div class="space-y-6">
    <div>
        <div class="flex items-center gap-2 mb-3"><i data-lucide="user" class="size-4 text-azul-800"></i><h3 class="text-sm font-bold uppercase text-azul-800">Identificación</h3></div>
        <div class="grid md:grid-cols-2 gap-4">
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Nombre completo <span class="text-red-500">*</span></label><input type="text" name="nombre" value="{{ old('nombre', $persona->nombre) }}" required autocomplete="name" placeholder="Ej. Jeremy Solano" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Cédula</label><input type="text" name="cedula" value="{{ old('cedula', $persona->cedula) }}" autocomplete="off" placeholder="Ej. 3-0456-0789" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"><p class="text-xs text-gray-400 mt-1">No se permite repetir una cédula.</p></div>
        </div>
    </div>

    <div class="border-t pt-5">
        <div class="flex items-center gap-2 mb-2"><i data-lucide="badge-check" class="size-4 text-azul-800"></i><h3 class="text-sm font-bold uppercase text-azul-800">Cargos habilitados</h3></div>
        <p class="text-xs text-gray-500 mb-3">Una persona puede tener varios cargos. Estos cargos determinan en qué firmas y responsables puede seleccionarse.</p>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach(\App\Models\Reciclaje\Personal::puestos() as $clave=>$texto)
                <label class="flex items-center gap-3 rounded-lg border border-gray-200 px-3 py-3 bg-gray-50 cursor-pointer hover:bg-white">
                    <input type="checkbox" name="puestos[]" value="{{ $clave }}" @checked(in_array($clave, $cargosActuales ?? [], true)) class="rounded text-azul-600 focus:ring-azul-600">
                    <span class="text-sm font-medium text-gray-700">{{ $texto }}</span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="border-t pt-5">
        <div class="flex items-center gap-2 mb-3"><i data-lucide="phone" class="size-4 text-azul-800"></i><h3 class="text-sm font-bold uppercase text-azul-800">Contacto</h3></div>
        <div class="grid md:grid-cols-2 gap-4">
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Teléfono</label><input type="text" name="telefono" value="{{ old('telefono', $persona->telefono) }}" autocomplete="tel" placeholder="Ej. 8888-8888" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
            <div><label class="block text-sm font-medium text-gray-700 mb-1">Correo electrónico</label><input type="email" name="email" value="{{ old('email', $persona->email) }}" autocomplete="email" placeholder="nombre@empresa.com" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
            <div><label class="block text-sm font-medium text-gray-700 mb-1"><i data-lucide="cake" class="mr-1 inline size-4 text-pink-500"></i>Fecha de nacimiento</label><input type="date" name="fecha_nacimiento" value="{{ old('fecha_nacimiento', optional($persona->fecha_nacimiento)->format('Y-m-d')) }}" max="{{ now()->subDay()->format('Y-m-d') }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"><p class="mt-1 text-xs text-gray-400">Para felicitarlo en su cumpleaños (opcional).</p></div>
        </div>
    </div>

    <div class="border-t pt-5">
        <label class="flex items-start gap-3 p-4 rounded-lg border bg-gray-50 cursor-pointer"><input type="checkbox" name="activo" value="1" @checked(old('activo', $persona->activo ?? true)) class="mt-0.5 rounded text-azul-600 focus:ring-azul-600"><span><span class="block text-sm font-semibold text-gray-800">Personal activo</span><span class="block text-xs text-gray-500 mt-0.5">Las personas inactivas permanecen en el historial, pero no aparecen normalmente en nuevas selecciones.</span></span></label>
    </div>
</div>

<div class="flex justify-end gap-3 mt-7 border-t pt-5">
    <a href="{{ $persona->exists ? route('reciclaje.personal.show', $persona) : route('reciclaje.personal.index') }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a>
    <button class="inline-flex items-center gap-2 px-6 py-2.5 bg-azul-800 hover:bg-oro-500 text-white rounded-lg font-semibold"><i data-lucide="save" class="size-4"></i> Guardar</button>
</div>
