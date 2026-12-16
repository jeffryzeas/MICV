<x-publico titulo="Iniciar sesión">
    <form method="POST" action="{{ route('login.iniciar') }}" class="space-y-4">
        @csrf
        <div class="relative">
            <label for="login-usuario" class="block text-xs font-semibold uppercase text-gray-500 mb-1">Usuario, correo o Telegram</label>
            <x-icono name="user" class="absolute left-3 top-[30px] size-4 text-gray-400" />
            <input type="text" id="login-usuario" name="usuario" value="{{ old('usuario') }}" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false"
                   class="campo pl-9 pr-3">
        </div>
        <div class="relative">
            <label for="login-password" class="block text-xs font-semibold uppercase text-gray-500 mb-1">Contraseña</label>
            <x-icono name="lock" class="absolute left-3 top-[30px] size-4 text-gray-400" data-password-icon />
            <input type="password" id="login-password" name="password" required autocomplete="current-password"
                   class="campo pl-9 pr-3">
        </div>
        <div class="flex items-center justify-between pt-1">
            <label class="flex items-center gap-2 text-sm text-gray-500"><input type="checkbox" name="recordar" value="1" class="rounded"> Recordarme</label>
            <a href="{{ route('recuperar.mostrar') }}" class="text-sm font-semibold text-[#0B3C74] hover:underline">¿Olvidó su contraseña?</a>
        </div>
        <button type="submit" data-cargando="Ingresando…"
                class="w-full text-white font-semibold uppercase text-sm tracking-wide py-3 rounded-lg transition-colors"
                style="background-color:#0B3C74;"
                onmouseover="this.style.backgroundColor='#C9971F'" onmouseout="this.style.backgroundColor='#0B3C74'">
            Ingresar
        </button>
        @include('partials.recaptcha', ['accion' => 'login'])
    </form>
    @if(\App\Services\WhatsApp\Acceso::disponible())
        <div class="relative my-4 text-center text-xs uppercase text-gray-400"><span class="relative z-10 bg-white px-2">o</span><span class="absolute inset-x-0 top-1/2 h-px bg-gray-100"></span></div>
        <a href="{{ route('login.whatsapp') }}" class="w-full inline-flex items-center justify-center gap-2 rounded-lg border-2 border-emerald-500 py-2.5 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">
            <x-icono name="message-circle" class="size-4" /> Entrar con un código por WhatsApp
        </a>
    @endif
    @if(\App\Models\Configuracion::actualSegura()?->registro_abierto)
        <div class="mt-6 pt-5 border-t border-gray-100 text-center">
            <p class="text-sm text-gray-500">¿Quiere hacer su propio currículum?</p>
            <a href="{{ route('registro.mostrar') }}" class="btn btn-sec mt-2 w-full">
                <x-icono name="user-plus" class="size-4" /> Crear mi cuenta gratis
            </a>
        </div>
    @endif
</x-publico>
