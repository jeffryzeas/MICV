<x-reciclaje.pagina titulo="Informe por cliente/proveedor" activo="rec-boletas">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-2"><i data-lucide="clipboard-list" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Informe de productos por cliente/proveedor</h2></div>
            <a href="{{ route('reciclaje.boletas.index') }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm px-4 py-2 rounded-lg"><i data-lucide="arrow-left" class="size-4"></i> Volver</a>
        </div>
        <p class="text-gray-500 text-sm mt-1">Qué productos entraron (recolección) y salieron (entrega) por cada cliente/proveedor.</p>
    </x-slot>

    <div class="max-w-4xl mx-auto space-y-6">
        <div class="bg-white rounded-xl shadow p-6">
            <form method="GET" class="flex flex-wrap items-end gap-3">
                <div class="min-w-[220px]">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Cliente / Proveedor</label>
                    <select name="proveedor" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
                        <option value="">— Elegí —</option>
                        @foreach ($nombres as $nom)<option value="{{ $nom }}" @selected($nombre === $nom)>{{ $nom }}</option>@endforeach
                    </select>
                </div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Desde</label><input type="date" name="desde" value="{{ $desde }}" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Hasta</label><input type="date" name="hasta" value="{{ $hasta }}" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="filter" class="size-4"></i> Ver</button>
                @if($nombre)<a href="{{ route('boletas.informePdf', ['proveedor' => $nombre, 'desde' => $desde, 'hasta' => $hasta]) }}" target="_blank" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="file-text" class="size-4"></i> Informe PDF</a>@endif
            </form>
        </div>

        <div class="bg-white rounded-xl shadow p-6">
            @if(!$nombre)
                <p class="text-center text-gray-400 py-8">Elegí un cliente/proveedor arriba para ver su informe.</p>
            @else
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 mb-3"><i data-lucide="user" class="size-4"></i> {{ $nombre }} <span class="text-xs font-normal text-gray-400">· {{ \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') }} a {{ \Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') }}</span></h3>
                @php $tE=0;$tS=0; @endphp
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Producto</th><th class="py-2 pr-3 text-center">Entró (recolección)</th><th class="py-2 pr-3 text-center">Salió (entrega)</th></tr></thead>
                        <tbody>
                        @foreach ($productos as $prod => $mov)
                            @php $tE+=$mov['entro']; $tS+=$mov['salio']; @endphp
                            <tr class="border-b last:border-0 {{ ($mov['entro']==0 && $mov['salio']==0) ? 'text-gray-300' : '' }}">
                                <td class="py-2 pr-3 {{ ($mov['entro']==0 && $mov['salio']==0) ? '' : 'font-medium text-gray-800' }}">{{ $prod }}</td>
                                <td class="py-2 pr-3 text-center {{ $mov['entro']>0 ? 'font-bold text-emerald-700' : '' }}">{{ $mov['entro'] }}</td>
                                <td class="py-2 pr-3 text-center {{ $mov['salio']>0 ? 'font-bold text-amber-700' : '' }}">{{ $mov['salio'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr class="border-t-2 border-gray-200 font-bold"><td class="py-2 pr-3">TOTALES</td><td class="py-2 pr-3 text-center text-emerald-700">{{ $tE }}</td><td class="py-2 pr-3 text-center text-amber-700">{{ $tS }}</td></tr></tfoot>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-reciclaje.pagina>
