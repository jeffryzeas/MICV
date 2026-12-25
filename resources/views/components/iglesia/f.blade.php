@props(['n', 't', 'v' => null, 'tipo' => 'text', 'op' => null, 'vacio' => null, 'req' => false, 'nota' => null, 'filas' => 3])
{{-- Campo de formulario: n nombre, t texto, v valor, op opciones [valor => texto]. --}}
@php
    $v = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
    $punto = str_replace(['[', ']'], ['.', ''], $n);
    $val = old($punto, $v);
    $idc = 'igl-'.preg_replace('/[^a-z0-9]+/i', '-', $n).'-'.\Illuminate\Support\Str::random(4);
    $extra = $attributes->except('class');
@endphp
<div {{ $attributes->only('class')->class('min-w-0') }}>
    <label for="{{ $idc }}" class="label-campo">{{ $t }}{{ $req ? ' *' : '' }}</label>
    @if($op !== null)
        <select id="{{ $idc }}" name="{{ $n }}" class="campo" @required($req) {{ $extra }}>@if($vacio !== null)<option value="">{{ $vacio }}</option>@endif @foreach($op as $k => $x)<option value="{{ $k }}" @selected((string) $val === (string) $k)>{{ $x }}</option>@endforeach</select>
    @elseif($tipo === 'textarea')
        <textarea id="{{ $idc }}" name="{{ $n }}" rows="{{ $filas }}" class="campo" @required($req) {{ $extra }}>{{ $val }}</textarea>
    @else
        <input id="{{ $idc }}" type="{{ $tipo }}" name="{{ $n }}" value="{{ $val }}" class="campo" @required($req) {{ $extra }}>
    @endif
    @if($nota)<p class="mt-1.5 text-xs text-gray-500">{{ $nota }}</p>@endif
    @error($punto)<p class="mt-1.5 text-xs font-semibold text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
</div>
