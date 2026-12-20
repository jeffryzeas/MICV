@php
    $tipos = \App\Models\Reciclaje\Boleta::tiposEnvase();
    $marcado = function ($v) {
        if (is_bool($v)) return $v;
        if (is_numeric($v)) return (int)$v === 1;
        $v = mb_strtolower(trim((string)$v));
        return $v !== '' && !in_array($v, ['0','no','false'], true);
    };

    if (is_array(old('item'))) {
        $filas = collect(old('item'))->map(function ($item, $i) {
            return [
                'item' => $item,
                'cant' => old("cant.$i"),
                'entrega' => old("entrega.$i"),
                'recoleccion' => old("recoleccion.$i"),
                'peso' => old("peso.$i"),
                'otro' => old("otro.$i"),
            ];
        })->values()->all();
    } else {
        $guardados = collect($boleta->detalles ?? [])->values();
        $usados = [];
        $filas = [];
        foreach ($tipos as $tipo) {
            $idx = null;
            foreach ($guardados as $k => $g) {
                if (!isset($usados[$k]) && data_get($g, 'item') === $tipo) { $idx = $k; break; }
            }
            if ($idx !== null) {
                $filas[] = $guardados[$idx];
                $usados[$idx] = true;
            } else {
                $filas[] = ['item'=>$tipo, 'cant'=>null, 'entrega'=>false, 'recoleccion'=>false, 'peso'=>null, 'otro'=>null];
            }
        }
        foreach ($guardados as $k => $g) {
            if (!isset($usados[$k])) $filas[] = $g;
        }
    }

    $nombreTipoActual = old('nombre_tipo', $nombreTipo ?? 'proveedor');
    $nombreIdActual = old('nombre_id', $nombreIdSeleccionado);
    $personalId = old('firma_reciclaje_personal_id', $personalSeleccionado);
    $tipoFirmaCliente = old('firma_cliente_tipo', $firmaClienteTipo ?? 'proveedor');
    $firmaClienteIdActual = old('firma_cliente_id', $firmaClienteId);
    $otroNombre = old('firma_cliente_otro_nombre', $tipoFirmaCliente === 'otro' ? $boleta->firma_cliente_nombre : '');
    $otroCedula = old('firma_cliente_otro_cedula', $tipoFirmaCliente === 'otro' ? $boleta->firma_cliente_cedula : '');

    $proveedoresJs = $proveedores->mapWithKeys(fn($p) => [(string)$p->id => [
        'direccion'=>$p->direccion ?? '',
        'nombre'=>$p->nombre ?? '',
        'cedula'=>$p->cedula ?? '',
    ]])->all();
    $clientesJs = $clientes->mapWithKeys(fn($c) => [(string)$c->id => [
        'direccion'=>$c->direccion ?? '',
        'nombre'=>($c->contacto ?: $c->nombre) ?? '',
    ]])->all();
@endphp

@if ($errors->any())
    <div class="mb-4 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg">
        <ul class="list-disc list-inside text-sm">
            @foreach ($errors->all() as $e) <li>{{ $e }}</li> @endforeach
        </ul>
    </div>
@endif

<div class="grid md:grid-cols-3 gap-5 mb-6">
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">N.° de Boleta</label>
        <input type="text" name="numero" value="{{ old('numero', $boleta->numero) }}"
               class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500" required>
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Fecha</label>
        <input type="date" name="fecha" value="{{ old('fecha', optional($boleta->fecha)->format('Y-m-d')) }}"
               class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500" required>
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Responsable</label>
        <input type="text" name="responsable" value="{{ old('responsable', $boleta->responsable) }}"
               class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500">
    </div>

    <div class="md:col-span-2">
        <label class="block text-sm font-medium text-gray-700 mb-1">Nombre</label>
        <div class="grid sm:grid-cols-2 gap-2 mb-3">
            @foreach(['cliente' => 'Cliente registrado', 'proveedor' => 'Proveedor registrado'] as $valor => $texto)
                <label class="flex items-center gap-2 border rounded-lg px-3 py-2 bg-white cursor-pointer">
                    <input type="radio" name="nombre_tipo" value="{{ $valor }}" @checked($nombreTipoActual === $valor) class="text-azul-800 focus:ring-azul-600">
                    <span class="text-sm">{{ $texto }}</span>
                </label>
            @endforeach
        </div>
        <input type="hidden" name="nombre_id" id="nombreBoletaId" value="{{ $nombreIdActual }}">
        <input type="search" id="buscarNombreBoleta" placeholder="Escriba para filtrar la lista seleccionada…"
               class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 mb-2">

        <div id="panelNombreProveedor" class="nombre-panel">
            <select id="selectNombreProveedor" class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500">
                <option value="">Seleccione proveedor</option>
                @foreach($proveedores as $p)
                    <option value="{{ $p->id }}" data-busqueda="{{ mb_strtolower($p->nombre.' '.$p->cedula) }}" @selected($nombreTipoActual === 'proveedor' && (string)$nombreIdActual === (string)$p->id)>
                        {{ $p->nombre }}{{ $p->cedula ? ' · '.$p->cedula : '' }}{{ !$p->activo ? ' · Inactivo' : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <div id="panelNombreCliente" class="nombre-panel">
            <select id="selectNombreCliente" class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500">
                <option value="">Seleccione cliente</option>
                @foreach($clientes as $c)
                    <option value="{{ $c->id }}" data-busqueda="{{ mb_strtolower(($c->nombre ?? '').' '.($c->contacto ?? '')) }}" @selected($nombreTipoActual === 'cliente' && (string)$nombreIdActual === (string)$c->id)>
                        {{ $c->nombre }}{{ $c->contacto ? ' · '.$c->contacto : '' }}{{ !$c->activo ? ' · Inactivo' : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <p class="text-xs text-gray-400 mt-1">En la boleta impresa solo se mostrará el campo <strong>Nombre</strong>, igual que en la boleta física.</p>
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Dirección</label>
        <input type="text" name="direccion" id="direccionBoleta" value="{{ old('direccion', $boleta->direccion) }}"
               class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500">
    </div>
</div>

<div class="flex items-center justify-between gap-3 mb-2">
    <div>
        <h3 class="text-sm font-semibold text-blue-800 uppercase">Detalle de envases</h3>
        <p class="text-xs text-gray-500 mt-0.5"><strong>Entrega = salida</strong> · <strong>Recolección = entrada</strong>. Una misma boleta puede tener ambas.</p>
    </div>
    <button type="button" id="agregarFilaBoleta" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg">
        <i data-lucide="plus" class="size-4"></i> Agregar fila
    </button>
</div>

<div class="overflow-x-auto border rounded-lg mb-6">
    <table class="min-w-full text-sm" id="tablaDetalleBoleta">
        <thead class="bg-blue-50 text-blue-800">
            <tr>
                <th class="px-3 py-2 text-left min-w-[235px]">Detalle</th>
                <th class="px-3 py-2 w-20">Cant.</th>
                <th class="px-3 py-2 w-24">Entrega</th>
                <th class="px-3 py-2 w-28">Recolección</th>
                <th class="px-3 py-2 w-24">Peso</th>
                <th class="px-3 py-2 min-w-[170px]">Otro / comentario</th>
                <th class="px-2 py-2 w-10"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100" id="filasBoleta">
            @foreach ($filas as $i => $fila)
                @php $esExtra = $i >= count($tipos); @endphp
                <tr data-fila-boleta>
                    <td class="px-2 py-1.5">
                        <select name="item[{{ $i }}]" class="w-full rounded border-gray-300 text-sm" required>
                            @foreach($tipos as $tipo)
                                <option value="{{ $tipo }}" @selected(data_get($fila,'item') === $tipo)>{{ $tipo }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td class="px-2 py-1"><input type="number" name="cant[{{ $i }}]" min="1" step="1" value="{{ data_get($fila,'cant') }}" class="w-full rounded border-gray-300 text-sm"></td>
                    <td class="px-2 py-1 text-center">
                        <input type="checkbox" name="entrega[{{ $i }}]" value="1" @checked($marcado(data_get($fila,'entrega'))) class="rounded border-gray-300 text-azul-800 focus:ring-azul-600 size-5">
                    </td>
                    <td class="px-2 py-1 text-center">
                        <input type="checkbox" name="recoleccion[{{ $i }}]" value="1" @checked($marcado(data_get($fila,'recoleccion'))) class="rounded border-gray-300 text-azul-800 focus:ring-azul-600 size-5">
                    </td>
                    <td class="px-2 py-1"><input type="number" min="0.01" step="0.01" name="peso[{{ $i }}]" value="{{ data_get($fila,'peso') }}" class="w-full rounded border-gray-300 text-sm"></td>
                    <td class="px-2 py-1"><input type="text" name="otro[{{ $i }}]" value="{{ data_get($fila,'otro') }}" placeholder="Ej. con forro, golpeado…" class="w-full rounded border-gray-300 text-sm"></td>
                    <td class="px-2 py-1 text-center">
                        @if($esExtra)
                            <button type="button" data-quitar-fila class="text-red-500 hover:text-red-700" title="Quitar fila"><i data-lucide="trash-2" class="size-4"></i></button>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<template id="templateFilaBoleta">
    <tr data-fila-boleta>
        <td class="px-2 py-1.5">
            <select name="item[__I__]" class="w-full rounded border-gray-300 text-sm" required>
                @foreach($tipos as $tipo)<option value="{{ $tipo }}">{{ $tipo }}</option>@endforeach
            </select>
        </td>
        <td class="px-2 py-1"><input type="number" name="cant[__I__]" min="1" step="1" class="w-full rounded border-gray-300 text-sm"></td>
        <td class="px-2 py-1 text-center"><input type="checkbox" name="entrega[__I__]" value="1" class="rounded border-gray-300 text-azul-800 focus:ring-azul-600 size-5"></td>
        <td class="px-2 py-1 text-center"><input type="checkbox" name="recoleccion[__I__]" value="1" class="rounded border-gray-300 text-azul-800 focus:ring-azul-600 size-5"></td>
        <td class="px-2 py-1"><input type="number" min="0.01" step="0.01" name="peso[__I__]" class="w-full rounded border-gray-300 text-sm"></td>
        <td class="px-2 py-1"><input type="text" name="otro[__I__]" placeholder="Ej. con forro, golpeado…" class="w-full rounded border-gray-300 text-sm"></td>
        <td class="px-2 py-1 text-center"><button type="button" data-quitar-fila class="text-red-500 hover:text-red-700" title="Quitar fila"><i data-lucide="trash-2" class="size-4"></i></button></td>
    </tr>
</template>

<h3 class="text-sm font-semibold text-blue-800 uppercase mb-2">Firmas</h3>
<div class="grid md:grid-cols-2 gap-5 mb-6">
    <div class="p-4 border rounded-lg bg-gray-50">
        <p class="text-xs font-semibold text-gray-500 mb-2">POR {{ mb_strtoupper((string) ($perfil->nombre ?? '')) }}</p>
        <label class="block text-xs text-gray-500 mb-1">Personal registrado</label>
        <select name="firma_reciclaje_personal_id" class="w-full rounded-lg border-gray-300 text-sm" required>
            <option value="">Seleccione personal</option>
            @foreach($personal as $p)
                <option value="{{ $p->id }}" @selected((string)$personalId === (string)$p->id)>{{ $p->nombre }}{{ $p->cedula ? ' · '.$p->cedula : '' }}{{ !$p->activo ? ' · Inactivo' : '' }}</option>
            @endforeach
        </select>
    </div>

    <div class="p-4 border rounded-lg bg-gray-50">
        <p class="text-xs font-semibold text-gray-500 mb-2">POR EL CLIENTE</p>
        <div class="grid sm:grid-cols-3 gap-2 mb-3">
            @foreach(['cliente'=>'Cliente','proveedor'=>'Proveedor','otro'=>'Otro'] as $valor=>$etiqueta)
                <label class="flex items-center gap-2 border rounded-lg px-3 py-2 bg-white cursor-pointer">
                    <input type="radio" name="firma_cliente_tipo" value="{{ $valor }}" @checked($tipoFirmaCliente === $valor) class="text-azul-800 focus:ring-azul-600">
                    <span class="text-sm">{{ $etiqueta }}</span>
                </label>
            @endforeach
        </div>
        <input type="hidden" name="firma_cliente_id" id="firmaClienteId" value="{{ $firmaClienteIdActual }}">

        <div id="firmaClienteCliente" class="firma-cliente-panel">
            <label class="block text-xs text-gray-500 mb-1">Cliente registrado</label>
            <select id="selectFirmaCliente" class="w-full rounded-lg border-gray-300 text-sm">
                <option value="">Seleccione cliente</option>
                @foreach($clientes as $c)
                    <option value="{{ $c->id }}" @selected($tipoFirmaCliente==='cliente' && (string)$firmaClienteIdActual===(string)$c->id)>
                        {{ $c->nombre }}{{ $c->contacto ? ' · '.$c->contacto : '' }}{{ !$c->activo ? ' · Inactivo' : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <div id="firmaClienteProveedor" class="firma-cliente-panel">
            <label class="block text-xs text-gray-500 mb-1">Proveedor registrado</label>
            <select id="selectFirmaProveedor" class="w-full rounded-lg border-gray-300 text-sm">
                <option value="">Seleccione proveedor</option>
                @foreach($proveedores as $p)
                    <option value="{{ $p->id }}" @selected($tipoFirmaCliente==='proveedor' && (string)$firmaClienteIdActual===(string)$p->id)>
                        {{ $p->nombre }}{{ $p->cedula ? ' · '.$p->cedula : '' }}{{ !$p->activo ? ' · Inactivo' : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <div id="firmaClienteOtro" class="firma-cliente-panel grid sm:grid-cols-2 gap-2">
            <div><label class="block text-xs text-gray-500 mb-1">Nombre</label><input type="text" name="firma_cliente_otro_nombre" value="{{ $otroNombre }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
            <div><label class="block text-xs text-gray-500 mb-1">Cédula</label><input type="text" name="firma_cliente_otro_cedula" value="{{ $otroCedula }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
        </div>
    </div>
</div>

<div class="mb-6">
    <label class="block text-sm font-medium text-gray-700 mb-1">Observaciones</label>
    <textarea name="observaciones" rows="2" class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500">{{ old('observaciones', $boleta->observaciones) }}</textarea>
</div>

<div class="flex justify-end gap-3">
    <a href="{{ route('reciclaje.boletas.index') }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a>
    <button class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition font-medium">Guardar</button>
</div>

@push('scripts')
<script>
(function(){
    const proveedores = @json($proveedoresJs);
    const clientes = @json($clientesJs);
    const buscar = document.getElementById('buscarNombreBoleta');
    const direccion = document.getElementById('direccionBoleta');
    const nombreId = document.getElementById('nombreBoletaId');
    const panelNombreProveedor = document.getElementById('panelNombreProveedor');
    const panelNombreCliente = document.getElementById('panelNombreCliente');
    const selectNombreProveedor = document.getElementById('selectNombreProveedor');
    const selectNombreCliente = document.getElementById('selectNombreCliente');

    function normalizar(v){
        return (v || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
    }
    function tipoNombreActual(){
        return document.querySelector('input[name="nombre_tipo"]:checked')?.value || 'proveedor';
    }
    function selectActivoNombre(){
        return tipoNombreActual() === 'cliente' ? selectNombreCliente : selectNombreProveedor;
    }
    function panelesNombre(){
        const t = tipoNombreActual();
        panelNombreProveedor.style.display = t === 'proveedor' ? 'block' : 'none';
        panelNombreCliente.style.display = t === 'cliente' ? 'block' : 'none';
    }
    function filtrarNombre(){
        const q = normalizar(buscar?.value || '');
        const select = selectActivoNombre();
        Array.from(select.options).forEach((o, i) => {
            if (i === 0) return;
            const txt = normalizar(o.dataset.busqueda || o.textContent || '');
            o.hidden = q && !txt.includes(q);
        });
    }
    function actualizarNombre(){
        panelesNombre();
        const t = tipoNombreActual();
        const select = selectActivoNombre();
        nombreId.value = select.value || '';
        if (t === 'proveedor') {
            const p = proveedores[String(select.value)] || null;
            if (p) direccion.value = p.direccion || '';
            if (tipoFirmaActual() === 'proveedor' && selProveedor && !selProveedor.value) {
                selProveedor.value = select.value || '';
                actualizarFirma();
            }
        } else {
            const c = clientes[String(select.value)] || null;
            if (c) direccion.value = c.direccion || '';
        }
        filtrarNombre();
    }
    buscar?.addEventListener('input', filtrarNombre);
    document.querySelectorAll('input[name="nombre_tipo"]').forEach(r => r.addEventListener('change', function(){
        buscar.value = '';
        actualizarNombre();
    }));
    selectNombreProveedor?.addEventListener('change', actualizarNombre);
    selectNombreCliente?.addEventListener('change', actualizarNombre);

    let indice = {{ count($filas) }};
    const cuerpo = document.getElementById('filasBoleta');
    const plantilla = document.getElementById('templateFilaBoleta');
    document.getElementById('agregarFilaBoleta')?.addEventListener('click', function(){
        const html = plantilla.innerHTML.replaceAll('__I__', String(indice++));
        cuerpo.insertAdjacentHTML('beforeend', html);
        if (window.lucide) lucide.createIcons();
    });
    cuerpo?.addEventListener('click', function(e){
        const b = e.target.closest('[data-quitar-fila]');
        if (b) b.closest('tr')?.remove();
    });

    const hiddenId = document.getElementById('firmaClienteId');
    const panelCliente = document.getElementById('firmaClienteCliente');
    const panelProveedor = document.getElementById('firmaClienteProveedor');
    const panelOtro = document.getElementById('firmaClienteOtro');
    const selCliente = document.getElementById('selectFirmaCliente');
    const selProveedor = document.getElementById('selectFirmaProveedor');

    function tipoFirmaActual(){ return document.querySelector('input[name="firma_cliente_tipo"]:checked')?.value || 'otro'; }
    function actualizarFirma(){
        const t = tipoFirmaActual();
        panelCliente.style.display = t==='cliente' ? 'block' : 'none';
        panelProveedor.style.display = t==='proveedor' ? 'block' : 'none';
        panelOtro.style.display = t==='otro' ? 'grid' : 'none';
        hiddenId.value = t==='cliente' ? (selCliente.value || '') : (t==='proveedor' ? (selProveedor.value || '') : '');
    }
    document.querySelectorAll('input[name="firma_cliente_tipo"]').forEach(r => r.addEventListener('change', actualizarFirma));
    selCliente?.addEventListener('change', actualizarFirma);
    selProveedor?.addEventListener('change', actualizarFirma);
    if (tipoFirmaActual() === 'proveedor' && selProveedor && !selProveedor.value && tipoNombreActual() === 'proveedor' && selectNombreProveedor?.value) {
        selProveedor.value = selectNombreProveedor.value;
    }
    actualizarFirma();
    actualizarNombre();
})();
</script>
@endpush
