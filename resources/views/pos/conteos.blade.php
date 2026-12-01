<x-layout titulo="Conteos de inventario" activo="pos-conteos">
    @include('pos._barra')
    <x-module-menu :items="[['url'=>route('pos.productos'),'label'=>'Volver a productos','icon'=>'arrow-left'],['url'=>route('pos.conteos.crear'),'label'=>'Registrar conteo','primary'=>true,'icon'=>'clipboard-check']]"/>
    <x-ui.panel title="Historial de conteos" icon="clipboard-check">
        <p class="text-sm text-gray-500 mb-4">Revise quién contó cada artículo, la cantidad anterior y el ajuste registrado en el kardex.</p>
        <div class="space-y-3">
        @forelse($conteos as $conteo)
            <details class="border border-gray-200 rounded-lg p-4"><summary class="cursor-pointer font-semibold flex flex-wrap gap-x-5 gap-y-1"><span>{{ $conteo->created_at->format('d/m/Y h:i A') }}</span><span>{{ $conteo->motivo }}</span><span class="text-gray-500 font-normal">{{ count($conteo->lineas) }} artículos · {{ $conteo->usuario?->name??'Usuario eliminado' }}</span></summary>
                <div class="overflow-x-auto mt-4"><table class="w-full text-sm"><thead><tr class="text-left border-b"><th class="p-2">Producto</th><th class="p-2">Anterior</th><th class="p-2">Contado</th><th class="p-2">Diferencia</th></tr></thead><tbody>@foreach($conteo->lineas as $l)<tr class="border-b"><td class="p-2">{{ $l['nombre'] }} <small>{{ $l['codigo'] }}</small></td><td class="p-2">{{ $l['antes'] }}</td><td class="p-2">{{ $l['contado'] }}</td><td class="p-2 {{ $l['diferencia']<0?'text-red-600':'text-emerald-700' }}">{{ $l['diferencia']>0?'+':'' }}{{ $l['diferencia'] }}</td></tr>@endforeach</tbody></table></div>
            </details>
        @empty<p class="py-8 text-center text-gray-500">Todavía no se han registrado conteos.</p>@endforelse
        </div><div class="mt-4">{{ $conteos->links() }}</div>
    </x-ui.panel>
</x-layout>
