<x-layout titulo="Registrar conteo físico" activo="pos-conteos">
    @include('pos._barra')
    <x-module-menu :items="[['url'=>route('pos.conteos.index'),'label'=>'Volver al historial','icon'=>'arrow-left']]"/>
    <x-ui.panel title="Seleccione los artículos que va a contar" icon="search">
        <form method="GET" class="flex flex-wrap gap-3"><input type="hidden" name="cyber" value="{{ $cyberPos->id }}"><input class="campo max-w-sm" type="search" aria-label="Buscar productos" id="q" name="q" value="{{ request('q') }}" maxlength="100" placeholder="Nombre o código"><x-ui.button type="submit" icon="search" variant="secondary">Buscar</x-ui.button></form>
    </x-ui.panel>
    <form method="POST" action="{{ route('pos.conteos.guardar',['cyber'=>$cyberPos->id]) }}" class="mt-5">
    @csrf<input type="hidden" name="token" value="{{ $token }}">
    <x-ui.panel title="Cantidades encontradas" icon="clipboard-check">
        <p class="text-sm text-gray-500 mb-4">Escriba la cantidad real. Deje vacío lo que no contó; escriba 0 si no queda ninguna unidad. El formulario vence en 30 minutos. Guarde esta página antes de cambiar la búsqueda.</p>
        <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr class="text-left border-b"><th class="p-3">Artículo</th><th class="p-3">Existencia actual</th><th class="p-3">Cantidad contada</th></tr></thead><tbody>
        @forelse($productos as $p)<tr class="border-b"><td class="p-3 font-semibold">{{ $p->nombre }}<small class="block text-gray-500 font-normal">{{ $p->codigo }} · {{ $p->unidad }}</small></td><td class="p-3 tabular-nums">{{ $p->stock }}</td><td class="p-3"><input class="campo w-32" aria-label="Cantidad contada de {{ $p->nombre }}" type="number" name="cantidades[{{ $p->id }}]" min="0" max="1000000" step="0.01" inputmode="decimal" value="{{ old('cantidades.'.$p->id) }}" placeholder="Sin contar"></td></tr>
        @empty<tr><td colspan="3" class="p-8 text-center text-gray-500">No hay artículos con control de existencias para esta búsqueda.</td></tr>@endforelse
        </tbody></table></div>
        <div class="mt-4">{{ $productos->links() }}</div>
        <div class="max-w-xl mt-5"><x-ui.field label="Motivo del conteo" for="motivo" required><input class="campo" id="motivo" name="motivo" required maxlength="120" value="{{ old('motivo') }}" placeholder="Ejemplo: conteo semanal de papelería"></x-ui.field></div>
        <div class="mt-5 flex flex-wrap gap-3"><x-ui.button type="submit" icon="save" :disabled="$productos->isEmpty()">Guardar conteo y ajustar existencias</x-ui.button><x-ui.button :href="route('pos.conteos.index')" variant="secondary" icon="x">Cancelar</x-ui.button></div>
    </x-ui.panel></form>
</x-layout>
