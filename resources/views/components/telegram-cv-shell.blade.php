@props(['titulo', 'tab' => 'envios'])
<x-layout :titulo="$titulo" activo="telegram-cv">
    <div class="gestion tgcv">
        <nav class="flex flex-wrap gap-2 border-b border-gray-200 pb-4 mb-5" aria-label="Envíos por Telegram">
            @foreach(['envios'=>['admin.telegram-cv.index',auth()->user()->esAdmin()?'Envíos del sistema':'Mis envíos','history'],'nuevo'=>['admin.telegram-cv.crear','Nuevo envío','send'],'cuenta'=>['admin.telegram-cv.cuenta','Cuenta de Telegram','smartphone']] as $key=>$item)
                @continue($key==='cuenta' && !auth()->user()->esAdmin())
                <a href="{{ route($item[0]) }}" @class(['btn', 'btn-pri'=>$tab===$key, 'btn-sec'=>$tab!==$key]) @if($tab===$key) aria-current="page" @endif>
                    <x-icono :name="$item[2]" class="size-4" />{{ $item[1] }}
                </a>
            @endforeach
        </nav>
        {{ $slot }}
    </div>
    @push('scripts')
        <script src="{{ asset('js/telegram-cv.js') }}?v={{ filemtime(public_path('js/telegram-cv.js')) }}" defer></script>
    @endpush
</x-layout>
