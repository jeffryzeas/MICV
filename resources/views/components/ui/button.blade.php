@props(['href'=>null,'variant'=>'primary','icon'=>null,'type'=>'button'])
@php
    if($icon===null){
        $texto=mb_strtolower(trim(strip_tags((string)$slot)));
        $icon=match(true){
            str_starts_with($texto,'guardar')=>'save',str_starts_with($texto,'registrar')=>'plus',
            str_starts_with($texto,'enviar')=>'send',str_starts_with($texto,'confirmar')=>'check',
            str_starts_with($texto,'cancelar')=>'x',str_starts_with($texto,'volver')=>'arrow-left',
            str_starts_with($texto,'editar')=>'pencil',str_starts_with($texto,'descargar')=>'download',
            str_starts_with($texto,'exportar')=>'download',str_starts_with($texto,'buscar')=>'search',
            str_starts_with($texto,'imprimir')=>'printer',str_starts_with($texto,'revocar')=>'ban',
            str_starts_with($texto,'reintentar')=>'refresh-cw',str_starts_with($texto,'copiar')=>'copy',
            default=>null,
        };
    }
@endphp
@php($variants=['primary'=>'btn-pri','secondary'=>'btn-sec','danger'=>'btn-danger'])
@if($href)<a href="{{ $href }}" {{ $attributes->class(['btn',$variants[$variant]??'btn-sec']) }}>@if($icon)<x-icono :name="$icon" class="size-4"/>@endif<span>{{ $slot }}</span></a>@else<button type="{{ $type }}" {{ $attributes->class(['btn',$variants[$variant]??'btn-sec']) }}>@if($icon)<x-icono :name="$icon" class="size-4"/>@endif<span>{{ $slot }}</span></button>@endif
