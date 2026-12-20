<x-reciclaje.pagina titulo="Informe de Estañones" activo="rec-informes_estanones">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <i data-lucide="file-spreadsheet" class="size-5 text-azul-800"></i>
                    <h2 class="text-xl font-bold text-azul-950">Informe de Estañones</h2>
                </div>
                <p class="text-sm text-gray-500 mt-1">Informe mensual de recolecciones registradas en boletas de proveedores.</p>
            </div>
        </div>
    </x-slot>

    <div class="max-w-6xl mx-auto space-y-6">
        @if(session('ok'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('ok') }}</div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="bg-white rounded-xl shadow p-6">
            <div class="flex items-start justify-between gap-4 flex-wrap mb-5">
                <div>
                    <h3 class="font-bold text-azul-950">Solicitar informe mensual</h3>
                    <p class="text-sm text-gray-500 mt-1">Solo se toma en cuenta <strong>Recolección</strong> y únicamente boletas asociadas a proveedores.</p>
                </div>
                <div class="inline-flex items-center gap-2 rounded-lg bg-azul-50 px-3 py-2 text-xs font-semibold text-azul-800">
                    <i data-lucide="calendar-range" class="size-4"></i>
                    Un informe por proveedor y mes
                </div>
            </div>

            <form method="POST" action="{{ route('reciclaje.informes-estanones.store') }}" class="grid md:grid-cols-[220px_1fr_auto] gap-4 items-end">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Mes del informe</label>
                    <input type="month" name="mes" value="{{ old('mes', $mes) }}" required class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Proveedor</label>
                    <select name="proveedor_id" required class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
                        <option value="">Seleccione proveedor</option>
                        @foreach($proveedores as $p)
                            <option value="{{ $p->id }}" @selected((string)old('proveedor_id', request('proveedor_id')) === (string)$p->id)>
                                {{ $p->nombre }}{{ $p->cedula ? ' · '.$p->cedula : '' }}{{ !$p->activo ? ' · Inactivo' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <button class="inline-flex justify-center items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white font-semibold px-5 py-2.5 rounded-lg">
                    <i data-lucide="file-plus-2" class="size-4"></i> Generar / Abrir
                </button>
            </form>
        </div>

        <div class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between flex-wrap gap-3 mb-4">
                <div>
                    <h3 class="font-bold text-azul-950">Informes generados</h3>
                    <p class="text-xs text-gray-500 mt-1">El mismo proveedor y mes conserva siempre el mismo número y código.</p>
                </div>
                <form method="GET" class="flex items-end gap-2">
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Filtrar proveedor</label>
                        <select name="proveedor_id" class="rounded-lg border-gray-300 text-sm">
                            <option value="">Todos</option>
                            @foreach($proveedores as $p)
                                <option value="{{ $p->id }}" @selected((string)request('proveedor_id') === (string)$p->id)>{{ $p->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="border border-gray-300 hover:bg-gray-50 rounded-lg px-3 py-2 text-sm font-semibold">Filtrar</button>
                    @if(request('proveedor_id'))<a href="{{ route('reciclaje.informes-estanones.index') }}" class="text-sm text-gray-500 px-2 py-2">Limpiar</a>@endif
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase text-gray-500 border-b">
                            <th class="py-2 pr-3">N.º</th>
                            <th class="py-2 pr-3">Código</th>
                            <th class="py-2 pr-3">Mes</th>
                            <th class="py-2 pr-3">Proveedor</th>
                            <th class="py-2 pr-3">Fecha informe</th>
                            <th class="py-2">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($informes as $informe)
                        <tr class="border-b last:border-0">
                            <td class="py-3 pr-3 font-bold text-azul-950">{{ $informe->numeroTexto() }}</td>
                            <td class="py-3 pr-3 font-mono text-xs font-semibold text-azul-800">{{ $informe->codigo }}</td>
                            <td class="py-3 pr-3">{{ ucfirst($informe->periodo->locale('es')->translatedFormat('F Y')) }}</td>
                            <td class="py-3 pr-3 font-medium">{{ $informe->proveedor_nombre }}</td>
                            <td class="py-3 pr-3 text-gray-500">{{ optional($informe->fecha_informe)->format('d/m/Y') }}</td>
                            <td class="py-3">
                                <div class="flex items-center gap-3">
                                    <a href="{{ route('reciclaje.informes-estanones.show', $informe) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="eye" class="size-3.5"></i> Ver</a>
                                    <a href="{{ route('reciclaje.informes-estanones.pdf', $informe) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-600 hover:text-azul-800"><i data-lucide="download" class="size-3.5"></i> PDF</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-gray-400">Todavía no se han generado informes mensuales.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $informes->links() }}</div>
        </div>
    </div>
</x-reciclaje.pagina>
