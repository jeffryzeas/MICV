<x-layout titulo="Mi perfil y contraseña" activo="perfil">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="bg-white rounded-xl shadow p-6">
            <h2 class="font-semibold text-azul-950 mb-4 flex items-center gap-2"><x-icono name="user-circle" class="size-[18px] text-oro-500" /> Mis datos</h2>
            <form method="POST" action="{{ route('perfil.update') }}" class="space-y-4">
                @csrf @method('PUT')
                <div><label class="block text-xs font-semibold uppercase text-azul-800 mb-1">Usuario</label>
                    <input type="text" value="{{ $user->usuario }}" disabled class="campo bg-gray-50 font-mono"></div>
                <div><label class="block text-xs font-semibold uppercase text-azul-800 mb-1">Nombre completo</label>
                    @if($user->esCliente() && $user->cliente)
                        <input type="hidden" name="name" value="{{ $user->cliente->nombreCompleto() }}">
                        <input type="text" value="{{ $user->cliente->nombreCompleto() }}" disabled class="campo bg-gray-50">
                        <p class="text-[11px] text-gray-500 mt-1">Es el mismo nombre de su CV. Para cambiarlo vaya a <a href="{{ route('mi-cv.editar') }}#sec-nombre" class="underline font-semibold">Mis datos</a>.</p>
                    @else
                    <input type="text" name="name" value="{{ old('name', $user->name) }}" required class="campo">
                    @endif
                </div>
                <div><label class="block text-xs font-semibold uppercase text-azul-800 mb-1">Correo</label>
                    <input type="email" name="email" value="{{ old('email', $user->email) }}" required class="campo"></div>
                <p class="text-xs text-gray-500">{{ $user->rolLegible() }}@if($user->cyber) · {{ $user->cyber->nombre }}@endif</p>
                <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-5 py-2.5 rounded-lg"><x-icono name="check" class="size-4" /> Guardar</button>
            </form>
        </div>
        <div class="bg-white rounded-xl shadow p-6">
            <h2 class="font-semibold text-azul-950 mb-4 flex items-center gap-2"><x-icono name="lock" class="size-[18px] text-oro-500" /> Cambiar contraseña</h2>
            <form method="POST" action="{{ route('perfil.password') }}" class="space-y-4">
                @csrf @method('PUT')
                <div><label class="block text-xs font-semibold uppercase text-azul-800 mb-1">Contraseña actual</label>
                    <input type="password" name="actual" required autocomplete="current-password" class="campo"></div>
                <div><label class="block text-xs font-semibold uppercase text-azul-800 mb-1">Nueva contraseña (mín. 8)</label>
                    <input type="password" name="password" required autocomplete="new-password" class="campo"></div>
                <div><label class="block text-xs font-semibold uppercase text-azul-800 mb-1">Repetir nueva contraseña</label>
                    <input type="password" name="password_confirmation" required autocomplete="new-password" class="campo"></div>
                <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-5 py-2.5 rounded-lg"><x-icono name="key-round" class="size-4" /> Cambiar contraseña</button>
            </form>
        </div>
        @if($waDisponible || $user->whatsapp_verificado_en)
        <div class="bg-white rounded-xl shadow p-6 lg:col-span-2" id="whatsapp">
            <h2 class="font-semibold text-azul-950 mb-1 flex items-center gap-2"><x-icono name="message-circle" class="size-[18px] text-emerald-600" /> Entrar con WhatsApp</h2>
            <p class="text-sm text-gray-500 mb-4">Verifique su número una vez y después podrá entrar con un código que le llega por WhatsApp, sin escribir la contraseña.</p>
            @if($user->whatsapp_verificado_en)
                <div class="flex flex-wrap items-center gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3">
                    <x-icono name="badge-check" class="size-5 text-emerald-600" />
                    <p class="flex-1 text-sm text-emerald-900"><b>{{ \App\Services\WhatsApp\Acceso::bonito($user->whatsapp_telefono) }}</b> verificado el {{ $user->whatsapp_verificado_en->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}.</p>
                    <form method="POST" action="{{ route('perfil.whatsapp.quitar') }}" data-confirmar="¿Quitar el número de WhatsApp?" data-detalle="Ya no podrá entrar con un código por WhatsApp.">@csrf @method('DELETE')
                        <button class="btn btn-sec !py-1.5 text-sm"><x-icono name="trash-2" class="size-4" /> Quitar</button></form>
                </div>
            @endif
            @if($waDisponible)
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <form method="POST" action="{{ route('perfil.whatsapp.enviar') }}" class="space-y-2">@csrf
                    <label for="perfil-wa" class="block text-xs font-semibold uppercase text-azul-800">{{ $user->whatsapp_verificado_en ? 'Cambiar el número' : 'Su número de WhatsApp' }}</label>
                    <div class="flex gap-2">
                        <select name="codigo_pais" class="campo !w-28" aria-label="Código de país">@foreach($waPaises as $k => $t)<option value="{{ $k }}" @selected(old('codigo_pais', $user->cliente?->telefono_codigo_pais ?: '+506') === $k)>{{ $t }}</option>@endforeach</select>
                        <input id="perfil-wa" name="numero" value="{{ old('numero') }}" inputmode="tel" required class="campo flex-1" placeholder="8888 8888">
                    </div>
                    @error('wa_numero')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                    <button class="inline-flex items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold px-5 py-2.5 rounded-lg"><x-icono name="send" class="size-4" /> Enviarme el código</button>
                </form>
                @if($waPendiente)
                <form method="POST" action="{{ route('perfil.whatsapp.verificar') }}" class="space-y-2 rounded-lg bg-gray-50 p-4">@csrf
                    <label for="perfil-wa-codigo" class="block text-xs font-semibold uppercase text-azul-800">Código enviado a {{ $waPendiente }}</label>
                    <input id="perfil-wa-codigo" name="codigo" inputmode="numeric" maxlength="7" autocomplete="one-time-code" required placeholder="000000" class="w-full text-center tracking-[0.5em] font-mono text-xl border-2 border-gray-300 rounded-xl px-3 py-2">
                    @error('wa_codigo')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                    <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-5 py-2.5 rounded-lg"><x-icono name="check" class="size-4" /> Verificar</button>
                </form>
                @endif
            </div>
            @endif
        </div>
        @endif
    </div>

</x-layout>
