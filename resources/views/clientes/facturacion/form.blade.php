@php
    $editar = $cliente->exists;
    $tipo = old('tipo_persona', $cliente->tipo_persona ?: 'fisica');
    $ej = \App\Support\Ejemplos::de(auth()->user()->cyber?->pais); // ejemplos del país del negocio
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
                    <input name="primer_nombre" value="{{ old('primer_nombre', $cliente->primer_nombre) }}" required maxlength="150" class="campo mt-1.5" autocomplete="off" autofocus data-ej-fisica="Ej: María José" data-ej-juridica="Ej: Distribuidora El Sol S.A."></label>
                <label class="label-campo" data-solo="fisica">Primer apellido
                    <input name="primer_apellido" value="{{ old('primer_apellido', $cliente->primer_apellido) }}" maxlength="80" class="campo mt-1.5" autocomplete="off" placeholder="Ej: Mora"></label>
                <label class="label-campo" data-solo="fisica">Segundo apellido
                    <input name="segundo_apellido" value="{{ old('segundo_apellido', $cliente->segundo_apellido) }}" maxlength="80" class="campo mt-1.5" autocomplete="off" placeholder="Ej: Rojas"></label>
                <label class="label-campo">Nombre comercial <span class="font-normal text-gray-400">(opcional)</span>
                    <input name="nombre_comercial" value="{{ old('nombre_comercial', $cliente->nombre_comercial) }}" maxlength="150" class="campo mt-1.5" placeholder="Como lo conocen"></label>
                <label class="label-campo" data-solo="juridica">Persona de contacto
                    <input name="contacto_nombre" value="{{ old('contacto_nombre', $cliente->contacto_nombre) }}" maxlength="150" class="campo mt-1.5" placeholder="Ej: Luis Mora (compras)"></label>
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
                    <input name="numero_documento" id="numDoc" value="{{ old('numero_documento', $cliente->numero_documento) }}" maxlength="30" class="campo mt-1.5" inputmode="text" autocomplete="off"></label>
            </div>
            {{-- Ejemplo del tipo elegido y revisión mientras se escribe (la misma del CV) --}}
            <p id="docAyuda" class="mt-2 text-xs text-gray-500"></p>
            <div id="docEstado" class="mt-2 hidden rounded-lg px-3 py-2 text-sm" role="status" aria-live="polite"></div>
        </div>

        <div class="panel">
            <h2 class="mb-4 flex items-center gap-2 text-base font-bold text-azul-950"><x-icono name="phone" class="size-5"/>Contacto</h2>
            <div class="grid gap-4 sm:grid-cols-[110px_1fr]">
                <label class="label-campo">Código
                    <input name="telefono_codigo_pais" value="{{ old('telefono_codigo_pais', $cliente->telefono_codigo_pais ?: $codigoPais) }}" maxlength="6" class="campo mt-1.5"></label>
                <label class="label-campo">Teléfono
                    <input name="telefono" value="{{ old('telefono', $cliente->telefono) }}" maxlength="30" class="campo mt-1.5" inputmode="tel" autocomplete="off" placeholder="Ej: {{ $ej['telefono'] }}"></label>
            </div>
            <label class="mt-3 flex items-center gap-2 text-sm text-gray-700"><input type="hidden" name="telefono_whatsapp" value="0"><input type="checkbox" name="telefono_whatsapp" value="1" @checked(old('telefono_whatsapp', $cliente->telefono_whatsapp))> Este número tiene WhatsApp</label>
            <div class="mt-4 grid gap-4">
                <label class="label-campo">Correo (para enviarle el comprobante)
                    <input type="email" name="correo" value="{{ old('correo', $cliente->correo) }}" maxlength="150" class="campo mt-1.5" autocomplete="off" placeholder="Ej: {{ $ej['correo'] }}"></label>
                <label class="label-campo">Dirección
                    <textarea name="direccion" rows="2" maxlength="300" class="campo mt-1.5" placeholder="Ej: {{ $ej['direccion'] }}">{{ old('direccion', $cliente->direccion) }}</textarea></label>
            </div>
        </div>

        <div class="panel">
            <h2 class="mb-4 flex items-center gap-2 text-base font-bold text-azul-950"><x-icono name="hand-coins" class="size-5"/>Crédito y notas</h2>
            @if($puedeCredito)
                <label class="label-campo">Límite de crédito (fiado) <span class="font-normal text-gray-400">— vacío = sin límite{{ $cfg && !$cfg->credito_activo ? '; las ventas a crédito están apagadas en Configuración' : '' }}</span>
                    <input type="number" step="0.01" min="0" name="credito_limite" value="{{ old('credito_limite', $cuenta?->limite) }}" class="campo mt-1.5 sm:max-w-xs" inputmode="decimal" placeholder="Ej: {{ (float) $ej['precio'] * 30 }}"></label>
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

        // Documento: ejemplo del tipo elegido y revisión mientras se escribe (la misma del CV).
        (function () {
            var f = document.getElementById('formCliente'), tipo = f.querySelector('select[name=tipo_documento]'), num = document.getElementById('numDoc');
            var ayuda = document.getElementById('docAyuda'), est = document.getElementById('docEstado');
            var AYUDAS = @json(\App\Support\Documentos::ayudas() + ['juridica' => '10 dígitos, ej. 3-101-123456.']);
            var EJEMPLOS = { cedula_cr: '1-0234-0567', dimex: '155812345678', pasaporte: 'A1234567', juridica: '3-101-123456', cedula: '001-010190-0001A' };
            var URL = @json(route('api.consultar-documento')), CSRF = document.querySelector('meta[name=csrf-token]').content, ID = @json($cliente->id);
            var t = null, n = 0;
            function nombre() { var o = f.querySelector('input[name=primer_nombre]'); var p = (f.querySelector('input[name=tipo_persona]:checked') || {}).value || 'fisica'; o.placeholder = o.dataset['ej' + (p === 'juridica' ? 'Juridica' : 'Fisica')]; }
            function pintar(clase, html) { est.className = 'mt-2 rounded-lg px-3 py-2 text-sm ' + clase; est.innerHTML = html; est.classList.remove('hidden'); }
            function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
            function ayudar() {
                var k = tipo.value;
                num.disabled = !k; num.placeholder = k ? 'Ej: ' + (EJEMPLOS[k] || '') : 'Elija el tipo primero';
                ayuda.textContent = k ? (AYUDAS[k] || '') : 'Puede dejarlo sin identificación (cliente de contado).';
                revisar();
            }
            function revisar() {
                clearTimeout(t);
                var k = tipo.value, v = num.value.trim();
                if (!k || !v) { est.classList.add('hidden'); return; }
                t = setTimeout(async function () {
                    var mio = ++n;
                    if (k === 'juridica') {
                        var d = v.replace(/\D/g, '');
                        if (/^\d{10}$/.test(d)) pintar('bg-emerald-50 text-emerald-800', '✓ Cédula jurídica válida: <b>' + d[0] + '-' + d.substr(1, 3) + '-' + d.substr(4) + '</b>');
                        else pintar('bg-red-50 text-red-700', '✗ La cédula jurídica tiene 10 dígitos (ej. 3-101-123456).');
                        return;
                    }
                    try {
                        var r = await fetch(URL, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, body: JSON.stringify({ tipo_documento: k, numero_documento: v }) });
                        var j = await r.json(); if (mio !== n) return;
                        var val = k === 'cedula' ? j.cedula : j.cr;
                        if (j.bloqueado || (val && !val.valida)) { pintar('bg-red-50 text-red-700', '✗ ' + esc((val && val.errores && val.errores[0]) || 'Documento no válido.')); return; }
                        var extra = val && (val.resumen || (val.municipio ? val.municipio + ', ' + val.departamento : '')) ? ' · ' + esc(val.resumen || (val.municipio + ', ' + val.departamento)) : '';
                        var html = '✓ Válido: <b>' + esc(j.numero_ui || v) + '</b>' + extra;
                        if (j.existe && j.cliente && j.cliente.id && j.cliente.id !== ID) {
                            html += '<br><span class="text-azul-900">Ya es su cliente: <b>' + esc(j.cliente.nombre_completo) + '</b> · <a class="font-semibold underline" href="' + esc(j.cliente.url) + '">Ver ficha</a></span>';
                        } else if (j.existe && !(j.cliente && j.cliente.id === ID)) {
                            html += '<br><span class="text-azul-900">Ya está en MiCV' + (j.cliente ? ' (<b>' + esc(j.cliente.nombre_completo) + '</b>)' : '') + ': al guardar quedará como su cliente y se completan los datos que falten.</span>';
                        }
                        pintar('bg-emerald-50 text-emerald-800', html);
                    } catch (e) { est.classList.add('hidden'); }
                }, 350);
            }
            tipo.addEventListener('change', ayudar);
            num.addEventListener('input', revisar);
            f.querySelectorAll('input[name=tipo_persona]').forEach(function (r) { r.addEventListener('change', nombre); });
            nombre(); ayudar();
        })();
    </script>
</x-layout>
