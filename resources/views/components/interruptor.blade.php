@props(['name', 'value' => 1, 'marcado' => false, 'icono' => null, 'texto', 'nota' => null])
<label {{ $attributes->class('interruptor') }}>
    @if($icono)<x-icono :name="$icono" class="size-4 shrink-0 text-azul-800" />@endif
    <span class="min-w-0 flex-1">{{ $texto }}@if($nota)<small class="block text-xs font-normal text-gray-500">{{ $nota }}</small>@endif</span>
    <input type="checkbox" name="{{ $name }}" value="{{ $value }}" @checked($marcado)>
    <span class="palanca" aria-hidden="true"></span>
</label>
