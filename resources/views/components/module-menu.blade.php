@props(['items'=>[], 'label'=>'Acciones del módulo'])
<nav class="module-toolbar" aria-label="{{ $label }}">
    <div class="module-toolbar-links">
        @foreach($items as $item)
            @unless($item['primary'] ?? false)
                @php($texto=mb_strtolower($item['label']))
                @php($icono=$item['icon']??match(true){str_contains($texto,'volver')=>'arrow-left',str_contains($texto,'registr')=>'plus',str_contains($texto,'config')=>'settings',str_contains($texto,'recibid')=>'inbox',str_contains($texto,'enviad')=>'send',str_contains($texto,'export')=>'download',str_contains($texto,'perfil')=>'user',str_contains($texto,'empresa')=>'building-2',str_contains($texto,'historial')=>'history',default=>'list'})
                <x-ui.button :href="$item['url']" :icon="$icono" variant="secondary" :aria-current="($item['active']??false)?'page':null">{{ $item['label'] }}</x-ui.button>
            @endunless
        @endforeach
        {{ $slot }}
    </div>
    @if(collect($items)->contains(fn($item)=>$item['primary']??false))
        <div class="module-toolbar-primary">
            @foreach($items as $item)
                @if($item['primary'] ?? false)
                    <x-ui.button :href="$item['url']" :icon="$item['icon']??'plus'" :aria-current="($item['active']??false)?'page':null">{{ $item['label'] }}</x-ui.button>
                @endif
            @endforeach
        </div>
    @endif
</nav>
