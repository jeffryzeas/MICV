@php($s = $doc?->situacion())
<x-publico titulo="Validar documento" ancho="max-w-md">
    <div class="rounded-2xl bg-white p-6 text-gray-800 shadow-xl">
        @if($doc)
            @php([$col, $ic, $tt] = ['valido' => ['emerald', 'badge-check', 'Documento válido'], 'vencido' => ['amber', 'clock-alert', 'Documento vencido'], 'anulado' => ['red', 'ban', 'Documento anulado']][$s])
            <div class="igl-val igl-val-{{ $s }}"><x-icono :name="$ic" class="size-8 shrink-0" /><div><b class="block text-lg leading-tight">{{ $tt }}</b><span class="text-sm">Comprobado el {{ now('America/Managua')->format('d/m/Y') }} a las {{ now('America/Managua')->format('g:i a') }} (hora de Nicaragua)</span></div></div>
            <div class="my-5 flex items-center gap-3">@if($logo)<img src="{{ $logo }}" alt="" class="size-14 object-contain">@endif<div><b class="block leading-tight">{{ $doc->datos['iglesia']['nombre'] }}</b><span class="text-sm text-gray-500">{{ $doc->datos['iglesia']['denominacion'] ?? '' }}</span></div></div>
            <dl class="igl-datos !grid-cols-1">@foreach(['Documento' => $tipo, 'A nombre de' => $titular, 'Número' => $doc->numero, 'Emitido el' => \App\Services\Iglesia\Emisor::fecha($doc->fecha), 'Vence el' => $doc->vence_en ? \App\Services\Iglesia\Emisor::fecha($doc->vence_en) : null, 'Firma' => implode(', ', array_column($doc->datos['firmas'], 'nombre')), 'Código' => $doc->codigo] as $k => $v)@if($v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endif @endforeach</dl>
            <p class="mt-4 text-xs text-gray-500">Compare estos datos con el papel. Si algo no coincide, comuníquese con la iglesia.</p>
        @else
            @if($codigo)<div class="igl-val igl-val-anulado mb-5"><x-icono name="circle-x" class="size-8 shrink-0" /><div><b class="block text-lg leading-tight">No encontramos ese documento</b><span class="text-sm">El código {{ $codigo }} no pertenece a ningún documento emitido.</span></div></div>@endif
            <form action="{{ route('iglesia.validar.buscar') }}"><label class="label-campo" for="cod">Código del documento</label><input id="cod" name="codigo" class="campo mt-1 text-center font-mono uppercase tracking-widest" maxlength="20" required autocomplete="off" placeholder="Está junto al QR"><button class="btn btn-pri mt-4 w-full" type="submit">Comprobar</button></form>
        @endif
    </div>
</x-publico>
