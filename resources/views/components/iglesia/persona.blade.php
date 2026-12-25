@props(['n', 't', 'm' => null, 'req' => false, 'libre' => null, 'valorLibre' => null, 'nota' => null])
{{-- Buscador de miembro. n: campo del id; libre: campo de texto para escribir el nombre de alguien que no es miembro. --}}
@php($idp = 'igl-per-'.\Illuminate\Support\Str::random(5))
@php($actual = old($n) && (string) old($n) !== (string) $m?->id ? \App\Models\Iglesia\Miembro::find((int) old($n)) : $m)
<div {{ $attributes->class('min-w-0 relative') }} data-persona="{{ route('iglesia.miembros.buscar') }}" @if($libre) data-libre @endif>
    <label for="{{ $idp }}" class="label-campo">{{ $t }}{{ $req ? ' *' : '' }}</label>
    <input type="hidden" name="{{ $n }}" value="{{ $actual?->id }}" data-id>
    <div class="relative"><input id="{{ $idp }}" type="text" class="campo !pr-9" autocomplete="off" role="combobox" aria-expanded="false" @if($libre) name="{{ $libre }}" @endif value="{{ $actual?->nombreCompleto() ?? old((string) $libre, $valorLibre) }}" placeholder="{{ $libre ? 'Busque un miembro o escriba el nombre' : 'Escriba el nombre o la cédula' }}" @required($req)>
        <button type="button" class="absolute right-1 top-1 grid size-8 place-items-center text-gray-500" data-quitar aria-label="Quitar" @if(!$actual) hidden @endif><x-icono name="x" class="size-4" /></button></div>
    <div class="igl-lista" data-lista hidden></div>
    <p class="mt-1.5 text-xs {{ $actual ? 'text-emerald-700' : 'text-gray-500' }}" data-nota data-vacia="{{ $nota }}">{{ $actual ? 'Miembro '.$actual->codigo : $nota }}</p>
    @foreach(array_filter([$n, $libre]) as $e)@error($e)<p class="mt-1 text-xs font-semibold text-red-700 dark:text-red-300">{{ $message }}</p>@enderror @endforeach
</div>
