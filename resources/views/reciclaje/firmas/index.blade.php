<x-reciclaje.pagina titulo="Configuración de Firmas" activo="rec-firmas">
    <x-slot name="header">
        <div class="flex items-center gap-2"><i data-lucide="pen-tool" class="size-5 text-azul-800"></i><div><h2 class="text-xl font-bold text-azul-950">Configuración de Firmas</h2><p class="text-xs text-gray-500 mt-0.5">Defina quién queda seleccionado por defecto en los documentos.</p></div></div>
    </x-slot>
    <div class="max-w-5xl mx-auto">
        @if(session('ok'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('ok') }}</div>@endif
        @if($errors->any())<div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('reciclaje.firmas.update') }}" class="space-y-5">@csrf @method('PUT')
            @foreach($definiciones as $modulo=>$config)
                <section class="bg-white rounded-xl shadow p-6">
                    <h3 class="font-bold text-azul-950 mb-1">{{ $config['titulo'] }}</h3>
                    <p class="text-xs text-gray-500 mb-4">Solo aparecen personas activas. Cuando un campo exige un cargo específico, el sistema lo valida automáticamente.</p>
                    @if($modulo === 'despacho')
                        <div class="mb-4 rounded-lg border border-azul-100 bg-azul-50 px-3 py-2 text-xs text-azul-900">En Despacho solo se configura <strong>Reciclaje Envases (Gerente)</strong>. <strong>Cliente (recibe)</strong> se toma del Cliente y <strong>Chofer</strong> del Transporte.</div>
                    @endif
                    <div class="grid md:grid-cols-2 gap-4">
                        @foreach($config['campos'] as $campo=>$meta)
                            @php $cargoReq=$meta['cargo'] ?? null; $lista=$personalPorCargo[$cargoReq ?: '__cualquiera__'] ?? collect(); $clave=$modulo.'.'.$campo; $sel=old('firmas.'.$modulo.'.'.$campo, \App\Models\Reciclaje\FirmaConfiguracion::where('modulo',$modulo)->where('campo',$campo)->value('personal_id')); @endphp
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $meta['label'] }}</label>
                                <select name="firmas[{{ $modulo }}][{{ $campo }}]" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
                                    <option value="">— Sin predeterminar —</option>
                                    @foreach($lista as $p)<option value="{{ $p->id }}" @selected((string)$sel===(string)$p->id)>{{ $p->nombre }} · {{ $p->cargosTexto() }}</option>@endforeach
                                </select>
                                @if($cargoReq)
                                    <div class="text-[11px] text-gray-400 mt-1">Cargo requerido: {{ \App\Models\Reciclaje\Personal::puestos()[$cargoReq] ?? $cargoReq }}</div>
                                @else
                                    <div class="text-[11px] text-gray-400 mt-1">Puede elegir cualquier Personal activo que tenga al menos un cargo asignado.</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
            <div class="flex justify-end"><button class="inline-flex items-center gap-2 px-6 py-2.5 bg-azul-800 hover:bg-oro-500 text-white rounded-lg font-semibold"><i data-lucide="save" class="size-4"></i> Guardar configuración</button></div>
        </form>
    </div>
</x-reciclaje.pagina>
