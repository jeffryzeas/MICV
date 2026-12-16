<x-publico titulo="Código de WhatsApp">
    <div class="mb-5 flex items-start gap-3">
        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-emerald-50 text-emerald-600"><x-icono name="message-circle" class="size-6"/></span>
        <div>
            <h2 class="font-bold text-lg text-[#061a33]">Escriba el código</h2>
            <p class="text-sm text-gray-500">Lo enviamos por WhatsApp a <b class="whitespace-nowrap">{{ $numero }}</b>. En el mensaje puede tocar <b>«Copiar código»</b>. Vence en {{ $minutos }} minutos.</p>
        </div>
    </div>
    <form method="POST" action="{{ route('login.whatsapp.entrar') }}" class="space-y-4">
        @csrf
        <div>
            <label for="wa-codigo" class="block text-xs font-semibold uppercase text-gray-500 mb-1">Código de 6 dígitos</label>
            <input id="wa-codigo" type="text" name="codigo" inputmode="numeric" maxlength="7" autocomplete="one-time-code" required autofocus placeholder="000000"
                   class="w-full text-center tracking-[0.6em] font-mono text-2xl border-2 border-gray-300 rounded-xl px-3 py-3 focus:border-emerald-500 focus:outline-none">
            @error('codigo')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-500"><input type="checkbox" name="recordar" value="1" class="rounded"> Recordarme en este equipo</label>
        <button type="submit" data-cargando="Entrando…" class="w-full text-white font-semibold uppercase text-sm tracking-wide py-3 rounded-lg" style="background-color:#0B3C74;">Entrar</button>
    </form>
    <p class="text-center text-sm text-gray-500 mt-5"><a href="{{ route('login.whatsapp') }}" class="underline">Pedir otro código</a> · <a href="{{ route('login') }}" class="underline">Usar contraseña</a></p>
</x-publico>
