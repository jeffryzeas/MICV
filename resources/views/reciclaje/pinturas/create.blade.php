<x-reciclaje.pagina titulo="Nueva pintura" activo="rec-pinturas">
    <x-slot name="header"><div class="flex items-center gap-2"><i data-lucide="plus" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Nueva pintura</h2></div></x-slot>
    <div class="max-w-3xl mx-auto space-y-4">
        <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 text-sm text-amber-800 flex gap-3">
            <i data-lucide="alert-triangle" class="size-4 mt-0.5 shrink-0"></i>
            <div><strong>La pintura se registra una sola vez.</strong> Si la pintura ya existe, no cree otra: entre a ella y use <strong>Entrada</strong> para sumar las cubetas nuevas. El sistema no permite repetir el mismo nombre o código.</div>
        </div>
        @if($existentes->isNotEmpty())
        <div class="bg-white rounded-xl shadow p-5">
            <h3 class="text-xs font-bold uppercase text-azul-800 mb-3 flex items-center gap-2"><i data-lucide="paint-bucket" class="size-4"></i> Pinturas ya registradas</h3>
            <div class="divide-y divide-gray-100">
                @foreach($existentes as $ex)
                    <div class="flex items-center justify-between gap-3 py-2">
                        <div class="text-sm"><span class="font-medium text-gray-800">{{ $ex->nombre }}</span> @if($ex->codigo)<span class="font-mono text-xs text-gray-400">· {{ $ex->codigo }}</span>@endif<span class="text-xs text-gray-500"> — disponible {{ rtrim(rtrim(number_format($ex->disponible(),2),'0'),'.') }} cub</span></div>
                        <a href="{{ route('reciclaje.pinturas.show', [$ex, 'tab' => 'entrada']) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 hover:text-emerald-800"><i data-lucide="plus-circle" class="size-3.5"></i> Agregar entrada</a>
                    </div>
                @endforeach
            </div>
        </div>
        @endif
        <div class="bg-white rounded-xl shadow p-6"><form action="{{ route('reciclaje.pinturas.store') }}" method="POST">@csrf @include('reciclaje.pinturas._form')</form></div>
    </div>
</x-reciclaje.pagina>
