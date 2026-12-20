<x-reciclaje.pagina titulo="Perfil del negocio" activo="rec-perfil">
    <x-slot name="header"><div class="flex items-center gap-2"><i data-lucide="building" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Perfil del negocio</h2></div></x-slot>

    <div class="max-w-4xl mx-auto">
        <form action="{{ route('reciclaje.perfil.update') }}" method="POST" enctype="multipart/form-data" class="bg-white rounded-xl shadow p-6 space-y-6">
            @csrf @method('PUT')
            @if ($errors->any())<div class="rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

            <div>
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="info" class="size-4"></i> Datos generales</h3>
                <div class="grid md:grid-cols-2 gap-4">
                    <div class="md:col-span-2"><label class="block text-sm font-medium text-gray-700 mb-1">Nombre del negocio</label><input type="text" name="nombre" value="{{ old('nombre', $perfil->nombre) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">ID PYME</label><input type="text" name="id_pyme" value="{{ old('id_pyme', $perfil->id_pyme) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">Teléfono</label><input type="text" name="telefono" value="{{ old('telefono', $perfil->telefono) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
                    <div class="md:col-span-2"><label class="block text-sm font-medium text-gray-700 mb-1">Dirección</label><input type="text" name="direccion" value="{{ old('direccion', $perfil->direccion) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">Correo</label><input type="email" name="email" value="{{ old('email', $perfil->email) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
                </div>
            </div>

            <div>
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="quote" class="size-4"></i> Frase de los PDF</h3>
                <label class="block text-sm font-medium text-gray-700 mb-1">Frase que sale abajo de los documentos</label>
                <textarea name="frase_pdf" rows="2" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">{{ old('frase_pdf', $perfil->frase_pdf) }}</textarea>
            </div>

            <div>
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="palette" class="size-4"></i> Colores</h3>
                <div class="grid md:grid-cols-2 gap-4">
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">Color primario (azul)</label>
                        <div class="flex items-center gap-2"><input type="color" name="color_primario" value="{{ old('color_primario', $perfil->color_primario ?? '#0B3C74') }}" class="h-10 w-16 rounded border-gray-300"><span class="text-xs text-gray-400">Menú, botones y títulos</span></div>
                    </div>
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">Color secundario (dorado)</label>
                        <div class="flex items-center gap-2"><input type="color" name="color_secundario" value="{{ old('color_secundario', $perfil->color_secundario ?? '#c9971f') }}" class="h-10 w-16 rounded border-gray-300"><span class="text-xs text-gray-400">Acentos y resaltados</span></div>
                    </div>
                </div>
            </div>

            <div>
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="image" class="size-4"></i> Logos</h3>
                <div class="grid md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Logo principal</label>
                        @if(\App\Support\Reciclaje::imagenData($perfil->logo))
                            <img src="{{ \App\Support\Reciclaje::imagenData($perfil->logo) }}" class="h-16 mb-2 object-contain border rounded p-1">
                        @endif
                        <input type="file" name="logo" accept="image/*" class="block w-full text-sm text-gray-600">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Logo PYME</label>
                        @if(\App\Support\Reciclaje::imagenData($perfil->logo_pyme))
                            <img src="{{ \App\Support\Reciclaje::imagenData($perfil->logo_pyme) }}" class="h-16 mb-2 object-contain border rounded p-1">
                        @endif
                        <input type="file" name="logo_pyme" accept="image/*" class="block w-full text-sm text-gray-600">
                    </div>
                </div>
                            </div>

            <div class="flex justify-end">
                <button class="inline-flex items-center gap-2 px-6 py-2.5 bg-oro-500 hover:bg-oro-700 text-white rounded-lg font-semibold"><i data-lucide="save" class="size-4"></i> Guardar perfil</button>
            </div>
        </form>
    </div>
</x-reciclaje.pagina>
