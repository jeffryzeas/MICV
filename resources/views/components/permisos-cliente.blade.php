@props(['usuario'])
@php
    $seleccion = old('edicion_cliente_enviada')
        ? (array) old('edicion_cliente', [])
        : ($usuario?->edicion_cliente ?? array_keys(\App\Support\EdicionCliente::GRUPOS));
@endphp
<fieldset class="mt-5 rounded-lg border border-gray-200 p-4"><legend class="px-1 text-sm font-semibold text-azul-950">Permisos de edición del cliente</legend><input type="hidden" name="edicion_cliente_enviada" value="1"><p class="mb-4 text-sm text-gray-500">Seleccione qué puede modificar en su propia ficha. Si no selecciona ninguna opción, su portal será de consulta.</p><div class="grid grid-cols-1 gap-3 sm:grid-cols-2">@foreach(\App\Support\EdicionCliente::GRUPOS as $key=>$label)<label class="flex items-start gap-2 rounded-lg border border-gray-200 p-3 text-sm"><input class="casilla mt-0.5" type="checkbox" name="edicion_cliente[]" value="{{ $key }}" @checked(in_array($key,$seleccion,true))><span>{{ $label }}</span></label>@endforeach</div><p class="mt-3 text-xs text-gray-500">Estos permisos no permiten editar otras personas, administrar negocios ni cambiar roles o permisos del sistema.</p></fieldset>
@php
    $concede = \App\Support\ModulosCliente::concedibles(auth()->user());
    $modulosCliente = old('modulos_cliente_enviados') ? (array) old('modulos_cliente', []) : ($usuario ? \App\Support\ModulosCliente::de($usuario) : []);
@endphp
<fieldset class="mt-5 rounded-lg border border-gray-200 p-4" data-modulos>
    <legend class="px-1 text-sm font-semibold text-azul-950">Módulos que puede usar</legend>
    <input type="hidden" name="modulos_cliente_enviados" value="1">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-gray-500">Encienda o apague cada módulo del portal de esta persona. Sus datos no se borran al apagarlo.</p>
        <span class="flex gap-2"><button type="button" class="btn btn-sec !min-h-0 !py-1.5 text-xs" data-todos="1">Todos</button><button type="button" class="btn btn-sec !min-h-0 !py-1.5 text-xs" data-todos="0">Ninguno</button></span>
    </div>
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        @foreach(\App\Support\ModulosCliente::MODULOS as $key => [$label, $icono])
            @if(in_array($key, $concede, true))
                <x-interruptor name="modulos_cliente[]" :value="$key" :marcado="in_array($key, $modulosCliente, true)" :icono="$icono" :texto="$label" />
            @endif
        @endforeach
    </div>
</fieldset>
@include('partials.modulos-js')
