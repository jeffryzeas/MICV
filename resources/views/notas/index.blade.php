<x-layout titulo="Notas" activo="notas">
    <div id="notas" data-url="{{ route('notas.index') }}">
        <div class="panel mb-5 flex flex-wrap items-center gap-3">
            <div class="relative min-w-0 flex-1 basis-60"><x-icono name="search" class="pointer-events-none absolute left-3 top-3 size-4 text-gray-400" /><input id="nota-buscar" type="search" class="campo !pl-9" placeholder="Buscar en mis notas" aria-label="Buscar en mis notas"></div>
            <div class="nota-vistas" role="tablist">
                @foreach(['activas' => ['sticky-note', 'Notas'], 'recordatorios' => ['bell', 'Recordatorios'], 'archivadas' => ['archive', 'Archivadas'], 'papelera' => ['trash-2', 'Papelera']] as $k => [$ic, $t])
                    <button type="button" role="tab" data-vista="{{ $k }}" aria-selected="{{ $k === 'activas' ? 'true' : 'false' }}"><x-icono :name="$ic" class="size-4" /><span>{{ $t }}</span><b data-n="{{ $k }}"></b></button>
                @endforeach
            </div>
            <x-ui.button icon="plus" id="nota-nueva">Nueva nota</x-ui.button>
        </div>
        <div id="nota-etiquetas" class="mb-4 flex flex-wrap gap-2"></div>
        <div id="nota-lista" class="nota-grid"></div>
        <p id="nota-vacia" class="panel py-12 text-center text-sm text-gray-500" hidden></p>
    </div>

    <dialog id="nota-dialogo" class="nota-dialogo" aria-labelledby="nota-titulo">
        <form method="dialog" id="nota-form">
            <input id="nota-titulo" maxlength="200" placeholder="Título" aria-label="Título" autocomplete="off">
            <textarea id="nota-texto" maxlength="50000" rows="5" placeholder="Escriba su nota…" aria-label="Texto de la nota"></textarea>
            <div id="nota-items"></div>
            <button type="button" id="nota-item-mas" class="btn btn-sec mt-2 !min-h-0 !py-1.5 text-xs"><x-icono name="list-plus" class="size-4" />Agregar a la lista de tareas</button>
            <div class="nota-colores" role="radiogroup" aria-label="Color">@foreach(\App\Models\Nota::COLORES as $c)<label title="{{ ucfirst($c) }}"><input type="radio" name="color" value="{{ $c }}"><span class="nota-c-{{ $c }}"></span></label>@endforeach</div>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="label-campo">Recordarme<input id="nota-recordar" type="datetime-local" class="campo mt-1"></label>
                <label class="label-campo">Etiqueta<input id="nota-etiqueta" maxlength="40" class="campo mt-1" list="nota-etiquetas-lista" placeholder="Ej: Compras"></label><datalist id="nota-etiquetas-lista"></datalist>
            </div>
            <label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" id="nota-fijada" class="casilla">Fijar arriba</label>
            <p id="nota-error" class="mt-3 text-sm font-semibold text-red-700" role="alert" hidden></p>
            <div class="mt-5 flex justify-end gap-3"><x-ui.button variant="secondary" id="nota-cancelar">Cancelar</x-ui.button><x-ui.button type="submit" icon="save" id="nota-guardar">Guardar nota</x-ui.button></div>
        </form>
    </dialog>
    @push('scripts')<script>window.NOTAS = @json($notas, JSON_HEX_TAG | JSON_HEX_AMP);</script><script src="{{ asset('js/notas.js') }}?v=1"></script>@endpush
</x-layout>
