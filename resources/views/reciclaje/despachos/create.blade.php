<x-reciclaje.pagina titulo="Nuevo Despacho" activo="rec-despachos">
    <x-slot name="header">
        <div class="flex items-center gap-2"><i data-lucide="truck" class="size-5 text-oro-500"></i><h2 class="text-xl font-bold text-azul-950">Nuevo Despacho</h2></div>
        <p class="text-gray-500 text-sm mt-1">El despacho inicia la operación. Al guardar se generan la Orden de Trabajo, el Certificado y la Etiqueta.</p>
    </x-slot>

    @php
        $clientesJs = $clientes->mapWithKeys(fn($c) => [(string)$c->id => [
            'nombre'=>$c->nombre,
            'receptores'=>$c->receptores->map(fn($r)=>['id'=>$r->id,'nombre'=>$r->nombre,'cargo'=>$r->cargo])->values(),
        ]])->all();
        $transportesJs = $transportes->mapWithKeys(fn($t) => [(string)$t->id => [
            'transportista'=>$t->transportista,'conductor'=>$t->conductor,'placa'=>$t->placa,'vehiculo'=>$t->vehiculo,
        ]])->all();
    @endphp

    <div class="max-w-4xl mx-auto">
        <form action="{{ route('reciclaje.despachos.store') }}" method="POST" class="bg-white rounded-xl shadow p-6 space-y-6">
            @csrf
            @if ($errors->any())<div class="rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

            <section>
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="building-2" class="size-4"></i> Cliente</h3>
                @if($clientes->isEmpty())
                    <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-700">No hay clientes activos. <a href="{{ route('reciclaje.clientes.create') }}" class="font-semibold underline">Registre uno primero</a>.</div>
                @else
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Cliente <span class="text-red-500">*</span></label>
                            <select name="cliente_id" id="selCliente" required class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
                                <option value="">— Seleccione cliente —</option>
                                @foreach($clientes as $cli)<option value="{{ $cli->id }}" @selected((string)old('cliente_id')===(string)$cli->id)>{{ $cli->nombre }}</option>@endforeach
                            </select>
                            <p class="text-[11px] text-gray-400 mt-1">Contacto, teléfono y dirección se toman automáticamente de la ficha del cliente.</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Recibe / firma por el cliente <span class="text-red-500">*</span></label>
                            <select name="cliente_contacto_id" id="selRecibe" required class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"><option value="">— Primero seleccione cliente —</option></select>
                            <p id="msgRecibe" class="text-[11px] text-gray-400 mt-1">Solo aparecen personas registradas y autorizadas dentro de la ficha del cliente.</p>
                        </div>
                    </div>
                @endif
            </section>

            <section>
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="route" class="size-4"></i> Venta / entrega</h3>
                <div class="grid md:grid-cols-4 gap-4">
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">N.° de viaje <span class="text-red-500">*</span></label><input type="number" name="numero_viaje" value="{{ old('numero_viaje', $despacho->numero_viaje) }}" min="1" required class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">Fecha <span class="text-red-500">*</span></label><input type="date" name="fecha" value="{{ old('fecha', optional($despacho->fecha)->format('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">Factura N.° <span class="text-red-500">*</span></label><input type="text" name="factura" value="{{ old('factura') }}" required class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">Orden de compra <span class="text-red-500">*</span></label><input type="text" name="orden_compra" value="{{ old('orden_compra') }}" required class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
                </div>
            </section>

            <section>
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="truck" class="size-4"></i> Transporte</h3>
                <div class="grid md:grid-cols-2 gap-4 items-start">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Transporte <span class="text-red-500">*</span></label>
                        <select name="transporte_id" id="selTransporte" required class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
                            <option value="">— Seleccione transporte —</option>
                            @foreach($transportes as $tr)<option value="{{ $tr->id }}" @selected((string)old('transporte_id')===(string)$tr->id)>{{ $tr->transportista }}{{ $tr->placa ? ' · '.$tr->placa : '' }}</option>@endforeach
                        </select>
                        @if($transportes->isEmpty())<p class="text-[11px] text-red-600 mt-1">Debe registrar un transporte activo antes de crear el despacho.</p>@endif
                    </div>
                    <div id="preTransporte" class="hidden rounded-lg bg-azul-50 border border-azul-100 px-3 py-3 text-sm text-azul-950"></div>
                </div>
            </section>

            <section>
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="package" class="size-4"></i> Producto y lote</h3>
                <div class="grid md:grid-cols-2 gap-4">
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">Tipo de envase</label><select name="tipo_envase" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"><option value="metalico" @selected(old('tipo_envase','metalico')==='metalico')>Tambor Metálico</option><option value="plastico" @selected(old('tipo_envase')==='plastico')>Tambor Plástico</option><option value="ibc" @selected(old('tipo_envase')==='ibc')>Tanqueta IBC</option></select></div>
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">Capacidad</label><input type="text" name="capacidad" value="{{ old('capacidad', '200 L') }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
                </div>
            </section>

            <div class="flex justify-end gap-3 pt-2"><a href="{{ route('reciclaje.despachos.index') }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a><button class="inline-flex items-center gap-2 px-6 py-2.5 bg-oro-500 hover:bg-oro-700 text-white rounded-lg font-semibold"><i data-lucide="save" class="size-4"></i> Registrar despacho</button></div>
        </form>
    </div>

    <script>
    (function(){
        const clientes=@json($clientesJs), transportes=@json($transportesJs);
        const cli=document.getElementById('selCliente'), recibe=document.getElementById('selRecibe'), tr=document.getElementById('selTransporte'), pre=document.getElementById('preTransporte');
        const oldRecibe=@json((string)old('cliente_contacto_id',''));
        function cargarRecibe(){
            if(!recibe) return;
            const c=clientes[String(cli?.value)]||null;
            recibe.innerHTML='<option value="">— Seleccione quién recibe —</option>';
            (c?.receptores||[]).forEach(r=>{const o=document.createElement('option');o.value=r.id;o.textContent=r.nombre+(r.cargo?' · '+r.cargo:'');if(String(r.id)===oldRecibe)o.selected=true;recibe.appendChild(o);});
            recibe.disabled=!c || !(c.receptores||[]).length;
            const m=document.getElementById('msgRecibe'); if(m && c && !(c.receptores||[]).length)m.textContent='Este cliente no tiene personas autorizadas. Agréguelas en su perfil antes de continuar.'; else if(m)m.textContent='Solo aparecen personas registradas y autorizadas dentro de la ficha del cliente.';
        }
        function cargarTransporte(){const t=transportes[String(tr?.value)]||null;if(!pre)return;if(!t){pre.classList.add('hidden');pre.textContent='';return;}pre.classList.remove('hidden');pre.innerHTML='<strong>Transportista:</strong> '+(t.transportista||'—')+'<br><strong>Conductor:</strong> '+(t.conductor||'—')+' · <strong>Placa:</strong> '+(t.placa||'—')+(t.vehiculo?' · <strong>Vehículo:</strong> '+t.vehiculo:'');}
        cli?.addEventListener('change',cargarRecibe);tr?.addEventListener('change',cargarTransporte);cargarRecibe();cargarTransporte();
    })();
    </script>
</x-reciclaje.pagina>
