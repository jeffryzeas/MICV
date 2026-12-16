<x-publico titulo="Entrar con WhatsApp">
    <div class="mb-5 flex items-start gap-3">
        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-emerald-50 text-emerald-600"><x-icono name="message-circle" class="size-6"/></span>
        <div>
            <h2 class="font-bold text-lg text-[#061a33]">Entrar con un código por WhatsApp</h2>
            <p class="text-sm text-gray-500">Le enviamos un código de 6 dígitos a su WhatsApp. Funciona con el número que verificó en <b>Mi perfil</b>.</p>
        </div>
    </div>
    <form method="POST" action="{{ route('login.whatsapp.enviar') }}" class="space-y-4">
        @csrf
        <div>
            <label for="wa-numero" class="block text-xs font-semibold uppercase text-gray-500 mb-1">Número de WhatsApp</label>
            <div class="flex gap-2">
                <select name="codigo_pais" class="campo !w-28" aria-label="Código de país">
                    @foreach($paises as $k => $t)<option value="{{ $k }}" @selected(old('codigo_pais', '+506') === $k)>{{ $t }}</option>@endforeach
                </select>
                <input id="wa-numero" name="numero" value="{{ old('numero') }}" inputmode="tel" autocomplete="tel-national" required autofocus class="campo flex-1" placeholder="8888 8888">
            </div>
            @error('numero')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        @include('partials.antibot')
        <button type="submit" data-cargando="Enviando…" class="w-full inline-flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold uppercase text-sm tracking-wide py-3 rounded-lg transition-colors">
            <x-icono name="send" class="size-4"/> Enviarme el código
        </button>
    </form>
    <p class="text-center text-sm text-gray-500 mt-5"><a href="{{ route('login') }}" class="font-semibold text-[#0B3C74] hover:underline">Entrar con usuario y contraseña</a></p>
</x-publico>
