@props(['items'=>[], 'label'=>'Acciones del módulo'])
<nav class="module-toolbar" aria-label="{{ $label }}">
    <div class="module-toolbar-links">
        @foreach($items as $item)
            @unless($item['primary'] ?? false)
                <x-ui.button :href="$item['url']" variant="secondary" :aria-current="($item['active']??false)?'page':null">{{ $item['label'] }}</x-ui.button>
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
