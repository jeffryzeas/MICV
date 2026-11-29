@props(['items'=>[], 'label'=>'Acciones del módulo'])
<nav class="flex justify-end mb-5" aria-label="{{ $label }}">
    <details class="relative">
        <summary class="btn btn-sec cursor-pointer list-none">Acciones <x-icono name="chevron-down" class="size-4"/></summary>
        <div class="absolute right-0 top-full mt-2 z-40 w-64 max-w-[85vw] rounded-lg border border-gray-200 bg-white shadow-lg p-1">
            @foreach($items as $item)
                <a href="{{ $item['url'] }}" class="block px-3 py-2.5 text-sm text-gray-700 rounded hover:bg-gray-100 focus:bg-gray-100" @if($item['active']??false) aria-current="page" @endif>{{ $item['label'] }}</a>
            @endforeach
            {{ $slot }}
        </div>
    </details>
</nav>
