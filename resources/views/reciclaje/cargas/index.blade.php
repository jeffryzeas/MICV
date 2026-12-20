<x-reciclaje.pagina titulo="Carga" activo="rec-cargas">
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <div class="flex items-center gap-3">
                <div class="size-11 rounded-xl bg-azul-50 text-azul-800 flex items-center justify-center"><i data-lucide="package-check" class="size-5"></i></div>
                <div><h2 class="text-xl font-bold text-azul-950">Carga</h2><p class="text-sm text-gray-500">Control por viaje, bloques de estiba, auditoría y total cargado.</p></div>
            </div>
            <button type="button" onclick="const d=document.getElementById('nuevaCarga'); d.open=true; setTimeout(()=>d.scrollIntoView({behavior:'smooth',block:'start'}),20)" class="inline-flex items-center gap-2 bg-azul-800 hover:bg-azul-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="plus" class="size-4"></i> Nueva carga</button>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto space-y-5">
        @if ($errors->any())
            <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm"><div class="font-semibold mb-1">Revisá la información:</div><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif

        <section class="grid sm:grid-cols-3 gap-3">
            <div class="bg-white rounded-2xl ring-1 ring-gray-200 p-5"><div class="flex items-center justify-between"><span class="text-xs uppercase tracking-wide text-gray-500 font-semibold">En proceso</span><i data-lucide="loader-circle" class="size-4 text-amber-600"></i></div><div class="text-3xl font-bold text-amber-700 mt-2">{{ $resumen['abiertas'] }}</div><p class="text-xs text-gray-500 mt-1">Cargas todavía editables</p></div>
            <div class="bg-white rounded-2xl ring-1 ring-gray-200 p-5"><div class="flex items-center justify-between"><span class="text-xs uppercase tracking-wide text-gray-500 font-semibold">Finalizadas</span><i data-lucide="circle-check-big" class="size-4 text-emerald-600"></i></div><div class="text-3xl font-bold text-emerald-700 mt-2">{{ $resumen['finalizadas'] }}</div><p class="text-xs text-gray-500 mt-1">Cerradas para auditoría</p></div>
            <div class="bg-azul-950 text-white rounded-2xl p-5"><div class="flex items-center justify-between"><span class="text-xs uppercase tracking-wide text-white/70 font-semibold">Este mes</span><i data-lucide="calendar-days" class="size-4 text-oro-400"></i></div><div class="text-3xl font-bold mt-2">{{ $resumen['mes'] }}</div><p class="text-xs text-white/65 mt-1">Viajes registrados</p></div>
        </section>

        <details id="nuevaCarga" class="group bg-white rounded-2xl ring-1 ring-gray-200 overflow-hidden" @if($errors->any()) open @endif>
            <summary class="cursor-pointer list-none px-5 md:px-6 py-5 flex items-center justify-between gap-4 hover:bg-gray-50/60">
                <div><h3 class="font-bold text-azul-950 flex items-center gap-2"><i data-lucide="truck" class="size-4"></i> Crear nueva carga</h3><p class="text-sm text-gray-500 mt-1">El formulario permanece cerrado mientras no lo necesités.</p></div>
                <i data-lucide="chevron-down" class="size-5 text-gray-400 transition group-open:rotate-180"></i>
            </summary>
            <div class="border-t border-gray-100 p-5 md:p-6">
                <form action="{{ route('reciclaje.cargas.store') }}" method="POST" class="space-y-4">
                    @csrf
                    <div class="grid lg:grid-cols-[minmax(0,1fr)_190px_auto] gap-4 items-end">
                        <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Título de la carga *</label><input name="titulo" value="{{ old('titulo') }}" required maxlength="180" placeholder="Ej. Carga de tráiler Nica" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                        <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Fecha *</label><input type="date" name="fecha" value="{{ old('fecha', now()->format('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                        <button class="inline-flex justify-center items-center gap-2 bg-azul-800 hover:bg-azul-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="arrow-right" class="size-4"></i> Crear y abrir</button>
                    </div>
                    <details class="group rounded-xl border border-gray-200 bg-gray-50/70">
                        <summary class="cursor-pointer list-none px-4 py-3 flex items-center justify-between text-xs font-semibold text-gray-600"><span class="inline-flex items-center gap-2"><i data-lucide="sliders-horizontal" class="size-4"></i> Datos opcionales</span><i data-lucide="chevron-down" class="size-4 transition group-open:rotate-180"></i></summary>
                        <div class="border-t border-gray-200 p-4 grid md:grid-cols-2 gap-4">
                            <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Referencia</label><input name="referencia" value="{{ old('referencia') }}" maxlength="180" placeholder="Placa, destino, viaje..." class="w-full rounded-lg border-gray-300 text-sm"></div>
                            <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Observaciones generales</label><input name="observaciones" value="{{ old('observaciones') }}" maxlength="2000" placeholder="Opcional" class="w-full rounded-lg border-gray-300 text-sm"></div>
                        </div>
                    </details>
                </form>
            </div>
        </details>

        <section class="bg-white rounded-2xl ring-1 ring-gray-200 overflow-hidden">
            <div class="p-4 md:p-5 border-b border-gray-100">
                <form method="GET" class="grid md:grid-cols-[1fr_180px_auto] gap-3 items-end">
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Buscar carga</label><div class="relative"><i data-lucide="search" class="absolute left-3 top-2.5 size-4 text-gray-400"></i><input name="q" value="{{ $q }}" placeholder="Título, código o referencia..." class="w-full rounded-lg border-gray-300 pl-9 text-sm"></div></div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Estado</label><select name="estado" class="w-full rounded-lg border-gray-300 text-sm"><option value="abierta" @selected($estado==='abierta')>En proceso</option><option value="finalizada" @selected($estado==='finalizada')>Finalizadas</option><option value="todas" @selected($estado==='todas')>Todas</option></select></div>
                    <button class="inline-flex justify-center items-center gap-2 bg-gray-900 hover:bg-black text-white text-sm font-semibold px-5 py-2.5 rounded-lg"><i data-lucide="filter" class="size-4"></i> Aplicar</button>
                </form>
            </div>

            <div class="divide-y divide-gray-100">
                @forelse($cargas as $carga)
                    <a href="{{ route('reciclaje.cargas.show', $carga) }}" class="block p-5 hover:bg-gray-50/80 transition">
                        <div class="flex items-start justify-between gap-4 flex-wrap">
                            <div class="min-w-0"><div class="flex items-center gap-2 flex-wrap"><span class="font-mono text-xs font-bold text-azul-800 bg-azul-50 px-2 py-1 rounded">{{ $carga->codigo }}</span><span class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1 rounded-full {{ $carga->estado === 'finalizada' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}"><i data-lucide="{{ $carga->estado === 'finalizada' ? 'circle-check' : 'clock-3' }}" class="size-3.5"></i>{{ $carga->estado === 'finalizada' ? 'Finalizada' : 'En proceso' }}</span></div><h3 class="font-bold text-gray-950 mt-2 text-base">{{ $carga->titulo }}</h3><div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-gray-500 mt-2"><span class="inline-flex items-center gap-1"><i data-lucide="calendar" class="size-3.5"></i>{{ optional($carga->fecha)->format('d/m/Y') }}</span><span class="inline-flex items-center gap-1"><i data-lucide="layers-3" class="size-3.5"></i>{{ $carga->bloques_count }} bloque(s)</span>@if($carga->referencia)<span class="inline-flex items-center gap-1"><i data-lucide="bookmark" class="size-3.5"></i>{{ $carga->referencia }}</span>@endif</div></div>
                            <div class="inline-flex items-center gap-2 text-sm font-semibold text-azul-800">Abrir <i data-lucide="arrow-right" class="size-4"></i></div>
                        </div>
                    </a>
                @empty
                    <div class="py-14 text-center"><div class="size-12 rounded-full bg-gray-100 text-gray-400 flex items-center justify-center mx-auto"><i data-lucide="package-open" class="size-5"></i></div><p class="font-semibold text-gray-700 mt-3">No hay cargas con estos filtros.</p><p class="text-sm text-gray-400 mt-1">Creá una nueva carga para empezar a registrar bloques.</p></div>
                @endforelse
            </div>
            @if($cargas->hasPages())<div class="p-4 border-t border-gray-100">{{ $cargas->links() }}</div>@endif
        </section>
    </div>
</x-reciclaje.pagina>
