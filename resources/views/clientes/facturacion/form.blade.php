@php
    $editar = $cliente->exists;
    $tipo = old('tipo_persona', $cliente->tipo_persona ?: 'fisica');
@endphp
<x-layout :titulo="$editar ? 'Editar cliente' : 'Nuevo cliente'" activo="clientes">
    <form method="POST" action="{{ $editar ? route('clientes.update', $cliente) : route('clientes.store') }}" class="mx-auto max-w-3xl space-y-5" id="formCliente" data-tipo="{{ $tipo }}">
        @csrf @if($editar) @method('PUT') @endif

        <div class="panel">
            <h2 class="mb-4 flex items-center gap-2 text-base font-bold text-azul-950"><x-icono name="user-round" class="size-5"/>¿Quién es el cliente?</h2>
            <div class="mb-4 grid grid-cols-2 gap-2">
                <label class="cursor-pointer"><input type="radio" name="tipo_persona" value="fisica" class="peer sr-only" @checked($tipo === 'fisica')>
                    <span class="flex items-center justify-center gap-2 rounded-xl border-2 border-gray-200 px-3 py-3 text-sm font-semibold peer-checked:border-azul-800 peer-checked:bg-azul-50 peer-checked:text-azul-950"><x-icono name="user" class="size-4"/>Persona</span></label>
                <label class="cursor-pointer"><input type="radio" name="tipo_persona" value="juridica" class="peer sr-only" @checked($tipo === 'juridica')>
                    <span class="flex items-center justify-center gap-2 rounded-xl border-2 border-gray-200 px-3 py-3 text-sm font-semibold peer-checked:border-azul-800 peer-checked:bg-azul-50 peer-checked:text-azul-950"><x-icono name="building-2" class="size-4"/>Empresa</span></label>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="label-campo sm:col-span-2"><span data-solo="fisica">Nombre *</span><span data-solo="juridica">Razón social *</span>
                    <input name="primer_nombre" value="{{ old('primer_nombre', $cliente->primer_nombre) }}" required maxlength="150" class="campo mt-1.5" autocomplete="off" autofocus></label>
                <label class="label-campo" data-solo="fisica">Primer apellido
                    <input name="primer_apellido" value="{{ old('primer_apellido', $cliente->primer_apellido) }}" maxlength="80" class="campo mt-1.5" autocomplete="off"></label>
                <label class="label-campo" data-solo="fisica">Segundo apellido
                    <input name="segundo_apellido" value="{{ old('segundo_apellido', $cliente->segundo_apellido) }}" maxlength="80" class="campo mt-1.5" autocomplete="off"></label>
                <label class="label-campo">Nombre comercial <span class="font-normal text-gray-400">(opcional)</span>
                    <input name="nombre_comercial" value="{{ old('nombre_comercial', $cliente->nombre_comercial) }}" maxlength="150" class="campo mt-1.5" placeholder="Como lo conocen"></label>
                <label class="label-campo" data-solo="juridica">Persona de contacto
                    <input name="contacto_nombre" value="{{ old('contacto_nombre', $cliente->contacto_nombre) }}" maxlength="150" class="campo mt-1.5"></label>
            </div>
        </div>

        <div class="panel">
            <h2 class="mb-4 flex items-center gap-2 text-base font-bold text-azul-950"><x-icono name="id-card" class="size-5"/>Identificación para el comprobante</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="label-campo">Tipo
                    <select name="tipo_documento" class="campo mt-1.5">
                        <option value="">Sin identificación</option>
                        @foreach($documentos as $k => $t)<option value="{{ $k }}" @selected(old('tipo_documento', $cliente->tipo_documento ?: ($tipo === 'juridica' ? 'juridica' : array_key_first($documentos))) === $k)>{{ $t }}</option>@endforeach
                    </select></label>
                <label class="label-campo">Número
                    <input name="numero_documento" value="{{ old('numero_documento', $cliente->numero_documento) }}" maxlength="30" class="campo mt-1.5" inputmode="text" autocomplete="off"></label>
            </div>
        </div>

        <div class="panel">
            <h2 class="mb-4 flex items-center gap-2 text-base font-bold text-azul-950"><x-icono name="phone" class="size-5"/>Contacto</h2>
            <div class="grid gap-4 sm:grid-cols-[110px_1fr]">
                <label class="label-campo">Código
                    <input name="telefono_codigo_pais" value="{{ old('telefono_codigo_pais', $cliente->telefono_codigo_pais ?: $codigoPais) }}" maxlength="6" class="campo mt-1.5"></label>
                <label class="label-campo">Teléfono
                    <input name="telefono" value="{{ old('telefono', $cliente->telefono) }}" maxlength="30" class="campo mt-1.5" inputmode="tel" autocomplete="off"></label>
            </div>
            <label class="mt-3 flex items-center gap-2 text-sm text-gray-700"><input type="hidden" name="telefono_whatsapp" value="0"><input type="checkbox" name="telefono_whatsapp" value="1" @checked(old('telefono_whatsapp', $cliente->telefono_whatsapp))> Este número tiene WhatsApp</label>
            <div class="mt-4 grid gap-4">
                <label class="label-campo">Correo (para enviarle el comprobante)
                    <input type="email" name="correo" value="{{ old('correo', $cliente->correo) }}" maxlength="150" class="campo mt-1.5" autocomplete="off"></label>
                <label class="label-campo">Dirección
                    <textarea name="direccion" rows="2" maxlength="300" class="campo mt-1.5">{{ old('direccion', $cliente->direccion) }}</textarea></label>
            </div>
        </div>

        <div class="panel">
            <h2 class="mb-4 flex items-center gap-2 text-base font-bold text-azul-950"><x-icono name="hand-coins" class="size-5"/>Crédito y notas</h2>
            @if($puedeCredito)
                <label class="label-campo">Límite de crédito (fiado) <span class="font-normal text-gray-400">— vacío = sin límite{{ $cfg && !$cfg->credito_activo ? '; las ventas a crédito están apagadas en Configuración' : '' }}</span>
                    <input type="number" step="0.01" min="0" name="credito_limite" value="{{ old('credito_limite', $cuenta?->limite) }}" class="campo mt-1.5 sm:max-w-xs" inputmode="decimal"></label>
                @if($cuenta)<p class="mt-2 text-sm text-gray-600">Saldo actual: <b @class(['text-red-700' => (float) $cuenta->saldo > 0])>{{ $cfg?->dinero($cuenta->saldo) }}</b></p>@endif
            @endif
            <label class="label-campo mt-4 block">Notas internas
                <textarea name="notas" rows="2" maxlength="1000" class="campo mt-1.5" placeholder="Ej. paga los viernes, prefiere factura a nombre de la empresa…">{{ old('notas', $cliente->notas) }}</textarea></label>
        </div>

        <div class="sticky bottom-0 z-10 flex flex-wrap justify-end gap-2 rounded-xl border border-gray-200 bg-white/95 p-3 shadow-lg backdrop-blur sm:static sm:border-0 sm:bg-transparent sm:p-0 sm:shadow-none">
            <x-ui.button :href="$editar ? route('clientes.show', $cliente) : route('clientes.index')" variant="secondary" icon="x">Cancelar</x-ui.button>
            @if(!$editar && auth()->user()->tienePermiso('pos.vender'))
                <x-ui.button type="submit" name="despues" value="vender" variant="secondary" icon="shopping-cart">Guardar y vender</x-ui.button>
            @endif
            <x-ui.button type="submit" icon="save">Guardar cliente</x-ui.button>
        </div>
    </form>
    <script>
        // Persona / Empresa: muestra solo los campos que aplican (sin librerías).
        (function () {
            var f = document.getElementById('formCliente');
            function aplicar() {
                var t = (f.querySelector('input[name=tipo_persona]:checked') || {}).value || 'fisica';
                f.querySelectorAll('[data-solo]').forEach(function (el) { el.hidden = el.dataset.solo !== t; });
                var doc = f.querySelector('select[name=tipo_documento]');
                if (t === 'juridica' && doc && !doc.dataset.tocado) doc.value = 'juridica';
            }
            f.querySelectorAll('input[name=tipo_persona]').forEach(function (r) { r.addEventListener('change', aplicar); });
            var d = f.querySelector('select[name=tipo_documento]'); if (d) d.addEventListener('change', function () { d.dataset.tocado = '1'; });
            aplicar();
        })();
    </script>
</x-layout>
