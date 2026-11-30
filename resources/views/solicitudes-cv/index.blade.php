<x-layout titulo="Solicitudes de CV" activo="solicitudes-cv">
    <div class="scv-admin">
    <link rel="stylesheet" href="{{ asset('css/solicitudes-cv.css') }}?v={{ filemtime(public_path('css/solicitudes-cv.css')) }}">
    <p class="text-gray-500 mb-5">Genere un enlace para recibir los datos de un currículum. Revise la solicitud antes de guardar al cliente.</p>

    @unless(\App\Services\Recaptcha::activo())
        <div class="mb-5 border border-amber-200 bg-amber-50 text-amber-800 rounded-lg p-4 text-sm">
            Configure reCAPTCHA en Configuración → reCAPTCHA para habilitar la recepción de solicitudes.
        </div>
    @endunless

    @if($nuevo ?? false)
    <x-form-panel titulo="Crear enlace temporal" icono="link" class="mb-5">
        <form method="POST" action="{{ route('solicitudes-cv.crear') }}">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <x-ui.field label="Referencia de la solicitud" for="enlace-etiqueta" error="etiqueta" hint="Ejemplo: CV de María Pérez.">
                    <input class="campo" id="enlace-etiqueta" name="etiqueta" required maxlength="100" value="{{ old('etiqueta') }}" placeholder="Nombre o referencia">
                </x-ui.field>
                <x-ui.field label="Vigencia del enlace" for="enlace-tiempo" error="minutos" hint="El tiempo empieza al generar el enlace.">
                    <select class="campo" name="minutos" id="enlace-tiempo">
                        @foreach([15=>'15 minutos',30=>'30 minutos',60=>'1 hora',240=>'4 horas',1440=>'1 día',4320=>'3 días',10080=>'7 días',43200=>'30 días'] as $v=>$texto)
                            <option value="{{ $v }}" @selected((int)old('minutos',1440)===$v)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </x-ui.field>
                @if(auth()->user()->esAdmin())
                    <x-ui.field label="Negocio que recibirá los datos" for="enlace-negocio" error="cyber_id">
                        <select class="campo" name="cyber_id" id="enlace-negocio">
                            <option value="">Administración</option>
                            @foreach($cybers as $cyber)
                                <option value="{{ $cyber->id }}" @selected((string)old('cyber_id')===(string)$cyber->id)>{{ $cyber->nombre }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                @endif
            </div>
            <p class="mt-4 text-xs text-gray-500">Cada enlace recibe una solicitud. Funciona aunque cierre sesión y puede revocarlo antes del vencimiento.</p>
            <div class="mt-5 flex flex-wrap gap-3">
                <x-ui.button type="submit" icon="plus" :disabled="!\App\Services\Recaptcha::activo()">Generar enlace</x-ui.button>
            </div>
        </form>
    </x-form-panel>

    <x-ui.button :href="route('solicitudes-cv.index')" variant="secondary">Volver al listado</x-ui.button>
    @else
    <nav class="flex flex-wrap gap-2 mb-5" aria-label="Bandeja de solicitudes">
        <x-ui.button :href="route('solicitudes-cv.index')" variant="secondary">Todos los enlaces</x-ui.button>
        <x-ui.button :href="route('solicitudes-cv.recibidas')" variant="secondary" icon="inbox">Recibidas ({{ $conteos['recibidas'] }})</x-ui.button>
        <x-ui.button :href="route('solicitudes-cv.index',['estado'=>'pendientes'])" variant="secondary">Por revisar ({{ $conteos['pendientes'] }})</x-ui.button>
    </nav>
    <p class="text-sm text-gray-500 mb-5">Disponible significa que todavía no se han enviado datos. Comparta el enlace o abra el formulario. Cuando la persona lo envíe, aparecerá en <a class="underline font-semibold text-azul-800" href="{{ route('solicitudes-cv.recibidas') }}">Recibidas</a> para revisarlo y guardar al cliente.</p>
    <x-form-panel titulo="Solicitudes recibidas y enlaces" icono="inbox">
        <div class="flex justify-end mb-4"><x-ui.button :href="route('solicitudes-cv.nuevo')" icon="plus">Registrar solicitud</x-ui.button></div>
        <form method="GET" class="flex flex-wrap items-end gap-3 mb-5">
            <div class="w-full sm:w-56">
                <label class="label-campo" for="solicitudes-estado">Mostrar</label>
                <select class="campo" id="solicitudes-estado" name="estado">
                    <option value="">Todos los enlaces</option>
                    <option value="pendientes" @selected(request('estado')==='pendientes')>Por revisar</option>
                    <option value="recibidas" @selected(request('estado')==='recibidas')>Solicitudes recibidas</option>
                    <option value="disponibles" @selected(request('estado')==='disponibles')>Esperando datos</option>
                </select>
            </div>
            <x-ui.button type="submit" variant="secondary" icon="filter">Filtrar</x-ui.button>
            <span class="text-xs text-gray-500 py-2">{{ $solicitudes->total() }} registros · Horario de Costa Rica</span>
        </form>
        <div class="overflow-x-auto border border-gray-200 rounded-lg" role="region" aria-label="Solicitudes de currículum" tabindex="0">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 border-b border-gray-200 text-xs uppercase text-gray-500">
                    <tr><th class="px-4 py-3 font-semibold" scope="col">Solicitud</th><th class="px-4 py-3 font-semibold" scope="col">Estado</th><th class="px-4 py-3 font-semibold" scope="col">Vence</th><th class="px-4 py-3 font-semibold" scope="col">Acciones</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($solicitudes as $s)
                        <tr>
                            <td class="px-4 py-4 min-w-[220px]" data-label="Solicitud">
                                <p class="font-semibold text-azul-950">{{ $s->etiqueta }}</p>
                                <p class="mt-1 text-xs text-gray-500">{{ $s->cyber?->nombre ?? 'Administración' }}</p>
                                @if($s->recibido_en)<p class="mt-1 text-xs text-gray-500">Recibida {{ $s->recibido_en->timezone('America/Costa_Rica')->format('d/m/Y h:i A') }}</p><p class="mt-1 text-xs text-gray-500">{{ \App\Services\CvDatos::DISENOS[$s->diseno] ?? '' }}</p>@endif
                            </td>
                            <td class="px-4 py-4 whitespace-nowrap" data-label="Estado"><span class="inline-flex border rounded px-2 py-1 text-xs {{ match($s->estado()) {'Guardada'=>'border-green-200 bg-green-50 text-green-800','Por revisar'=>'border-blue-200 bg-blue-50 text-blue-800','Revocado','Descartada'=>'border-red-200 bg-red-50 text-red-800',default=>'border-gray-200 bg-gray-50 text-gray-600'} }}">{{ $s->estado() }}</span>@if($s->abierto())<p class="text-xs text-gray-500 mt-2">Esperando que la persona complete y envíe el formulario.</p>@endif</td>
                            <td class="px-4 py-4 whitespace-nowrap text-gray-600" data-label="Vence">{{ $s->vence_en->timezone('America/Costa_Rica')->format('d/m/Y h:i A') }}</td>
                            <td class="px-4 py-4" data-label="Acciones"><div class="flex flex-wrap gap-2 min-w-[180px]">
                                <x-ui.button :href="route('solicitudes-cv.ver',$s)" variant="secondary" icon="eye">{{ $s->recibido_en?'Ver solicitud':'Ver enlace' }}</x-ui.button>
                                @if($s->abierto())
                                    <x-ui.button :href="route('cv-enlace.abrir',$s->token)" variant="secondary" icon="external-link" target="_blank" rel="noopener noreferrer">Abrir formulario</x-ui.button>
                                    <button type="button" class="btn btn-sec" data-copiar-enlace="{{ route('cv-enlace.abrir',$s->token) }}"><x-icono name="copy" class="size-4"/>Copiar enlace</button>
                                    <form method="POST" action="{{ route('solicitudes-cv.revocar',$s) }}" data-jz-confirmar="¿Revocar este enlace?" data-jz-detalle="La persona ya no podrá abrirlo ni enviar datos.">@csrf<x-ui.button type="submit" variant="secondary" icon="link-2-off">Revocar</x-ui.button></form>
                                @endif
                                @if($s->recibido_en && !$s->atendida_en && !$s->descartada_en)
                                    @if(auth()->user()->tienePermiso('clientes.editar'))<x-ui.button :href="route('clientes.create',['solicitud_cv'=>$s->id])" variant="secondary" icon="file-pen-line">Revisar y guardar</x-ui.button>@endif
                                    <form method="POST" action="{{ route('solicitudes-cv.descartar',$s) }}" data-jz-confirmar="¿Descartar esta solicitud y borrar los datos recibidos?">@csrf<x-ui.button type="submit" variant="secondary" icon="trash-2">Descartar</x-ui.button></form>
                                @elseif($s->cliente_id && auth()->user()->tienePermiso('clientes.ver'))
                                    <x-ui.button :href="route('clientes.show',$s->cliente_id)" variant="secondary" icon="user-round">Ver cliente</x-ui.button>
                                @endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-gray-500">No hay solicitudes. Genere un enlace para empezar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $solicitudes->links() }}</div>
    </x-form-panel>
    @endif
    </div>
    @push('scripts')
    <script>
    document.querySelectorAll('[data-copiar-enlace]').forEach(b=>b.addEventListener('click',async()=>{
        try { await navigator.clipboard.writeText(b.dataset.copiarEnlace); b.textContent='Enlace copiado'; }
        catch { const input=document.createElement('input');input.value=b.dataset.copiarEnlace;input.readOnly=true;input.className='campo mt-2';input.setAttribute('aria-label','Enlace privado para copiar');b.after(input);input.select();input.setSelectionRange(0,input.value.length); }
    }));
    </script>
    @endpush
</x-layout>
