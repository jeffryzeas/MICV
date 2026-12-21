@props(['titulo' => 'Reciclaje', 'activo' => 'rec'])
{{-- Página de los módulos de reciclaje (antes REI) con el diseño de MiCV. --}}
@php
    $recNegocio = \App\Support\Reciclaje::negocio();
    $recNegocios = auth()->user()?->esAdmin() ? \App\Support\Reciclaje::negocios() : collect();
    $recPerfil = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
@endphp
<x-layout :titulo="$titulo" :activo="$activo">
    <div class="rec space-y-5"
         data-rec-ok="{{ session('ok') }}" data-rec-error="{{ session('error') }}" data-rec-errores="{{ $errors->any() ? $errors->first() : '' }}">
        @if($recNegocios->count() > 1)
            {{-- El administrador del sistema elige la recicladora --}}
            <form method="GET" class="flex flex-wrap items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm shadow-sm"
                  onsubmit="event.preventDefault(); location.href = this.querySelector('select').value;">
                <i data-lucide="recycle" class="size-4 text-azul-800"></i>
                <span class="font-semibold text-gray-600">Recicladora:</span>
                <select class="rounded-lg border-gray-300 text-sm" onchange="location.href = this.value">
                    @foreach($recNegocios as $n)
                        <option value="{{ route('reciclaje.negocio', $n) }}" @selected($recNegocio?->id === $n->id)>{{ $n->nombre }}</option>
                    @endforeach
                </select>
            </form>
        @endif

        @isset($header)
            <div class="rec-hd rounded-xl border border-gray-200 bg-white px-5 py-4 shadow-sm">
                {{ $header }}
            </div>
        @endisset

        {{ $slot }}
    </div>

    @push('scripts')
        <script src="{{ asset('js/reciclaje.js') }}?v=1"></script>
        {{-- Alpine.js (copia local, MIT): pestañas y edición en línea de las pantallas de REI --}}
        <script defer src="{{ asset('vendor/alpine.min.js') }}?v=3.14.9"></script>
    @endpush
</x-layout>
