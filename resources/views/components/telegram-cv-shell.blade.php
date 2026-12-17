@props(['titulo','tab'=>'envios'])
<x-layout :titulo="$titulo" activo="telegram-cv">
    <div class="gestion tgcv">
        @php
            $acciones=[['url'=>route('admin.telegram-cv.index'),'label'=>'Historial de envíos','active'=>$tab==='envios'],['url'=>route('admin.telegram-cv.crear'),'label'=>'Enviar currículum o mensaje','primary'=>true,'icon'=>'send','active'=>$tab==='nuevo']];
            if(auth()->user()->esAdmin())array_splice($acciones,1,0,[['url'=>route('admin.telegram-cv.chat'),'label'=>'Chats','icon'=>'messages-square','active'=>$tab==='chat']]);
            if(auth()->user()->esAdmin())$acciones[]=['url'=>route('admin.telegram-cv.cuenta'),'label'=>'Configurar cuenta de Telegram'];
        @endphp
        <x-module-menu :items="$acciones" label="Acciones de Telegram"/>
        {{ $slot }}
    </div>
    @push('scripts')<script src="{{ asset('js/telegram-cv.js') }}?v={{ filemtime(public_path('js/telegram-cv.js')) }}" defer></script>@endpush
</x-layout>
