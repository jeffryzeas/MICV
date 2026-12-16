<x-publico titulo="Crear mi cuenta" ancho="max-w-lg">
    <h2 class="font-bold text-lg text-[#061a33] mb-1">Cree su cuenta y haga su CV</h2>
    <p class="text-sm text-gray-500 mb-5">Es gratis. Le enviaremos un <b>código de 6 dígitos</b> por el medio que elija para verificar la cuenta.</p>
    <form method="POST" action="{{ route('registro.guardar') }}" class="space-y-4">
        @csrf @include('partials.antibot')
        <div>
            <label for="regPais" class="block text-xs font-semibold uppercase text-gray-500 mb-1">¿De qué país es su documento?</label>
            <div class="relative">
                <span id="regBandera" class="absolute left-3 top-1/2 -translate-y-1/2 text-xl leading-none pointer-events-none"><x-icono name="globe" class="size-5"/></span>
                <select name="pais" id="regPais" required class="campo appearance-none pl-11 pr-9 font-semibold text-gray-800">
                    @foreach(\App\Support\Pais::porRegion() as $region => $lista)
                        <optgroup label="{{ $region }}">
                            @foreach($lista as $cod => $p)<option value="{{ $cod }}" @selected(old('pais', 'NI') === $cod)>{{ $p['nombre'] }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
                <x-icono name="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 size-4 text-gray-400 pointer-events-none" />
            </div>
            
            <p class="text-[11px] text-gray-400 mt-1">Con esto adaptamos sus documentos, el seguro social, el código de teléfono y el CV. Si su país no está, elija "Otro país".</p>
        </div>
        @php
            $medios = ['correo' => ['mail', 'Correo electrónico']];
            if ($telegramDisponible ?? false) $medios['telegram'] = ['send', 'Telegram'];
            if ($whatsappDisponible ?? false) $medios['whatsapp'] = ['message-circle', 'WhatsApp'];
            $canalViejo = array_key_exists(old('canal'), $medios) ? old('canal') : 'correo';
            $codPais = collect(\App\Support\Pais::todos())->map(fn ($x) => $x['telefono'] ?? '')->filter();
            $telViejo = old('telefono_codigo', $codPais[old('pais', 'NI')] ?? '+505');
        @endphp
        <fieldset class="border-t border-gray-200 pt-4">
            <legend class="text-xs font-semibold uppercase text-gray-500 mb-2">Recibir el código por</legend>
            <div class="grid gap-2 {{ count($medios) === 3 ? 'grid-cols-3' : (count($medios) === 2 ? 'grid-cols-2' : 'grid-cols-1') }}">
                @foreach($medios as $k => [$icono, $texto])
                    <label class="flex cursor-pointer flex-col items-center gap-1 rounded-xl border-2 border-gray-200 px-2 py-2.5 text-center text-xs font-semibold text-gray-600 transition has-[:checked]:border-[#0B3C74] has-[:checked]:bg-[#0B3C74]/5 has-[:checked]:text-[#0B3C74]">
                        <input type="radio" name="canal" value="{{ $k }}" class="sr-only" @checked($canalViejo === $k)>
                        <x-icono :name="$icono" class="size-5 {{ $k === 'whatsapp' ? 'text-emerald-600' : '' }}"/>{{ $texto }}
                    </label>
                @endforeach
            </div>
            @error('canal')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            <div id="registro-telefono" class="mt-4" @if($canalViejo === 'correo') hidden @endif>
                <label class="block text-xs font-semibold uppercase text-gray-500 mb-1" for="registro-numero" id="registro-tel-etq">Número de {{ $canalViejo === 'whatsapp' ? 'WhatsApp' : 'Telegram' }}</label>
                <div class="flex gap-2">
                    <select name="telefono_codigo" id="registro-codigo" class="campo !w-32 shrink-0" aria-label="Código de país">
                        @foreach(\App\Support\Pais::telefonos() as $c => $t)<option value="{{ $c }}" @selected($telViejo === $c)>{{ $t }}</option>@endforeach
                    </select>
                    <input class="campo flex-1" type="tel" id="registro-numero" name="telefono_numero" value="{{ old('telefono_numero') }}" inputmode="tel" autocomplete="tel-national" placeholder="8888 7777" maxlength="20">
                </div>
                @error('telefono_telegram')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                @error('telefono_whatsapp')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                <p class="text-xs text-gray-500 mt-1" id="registro-tel-ayuda">{{ $canalViejo === 'whatsapp' ? 'Le llega un mensaje de WhatsApp con el código y el botón «Copiar código».' : 'El número debe permitir localizar su cuenta de Telegram.' }} Confirmar este número no verifica el correo.</p>
            </div>
        </fieldset>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="block text-xs font-semibold uppercase text-gray-500 mb-1">Primer nombre</label>
                <input type="text" name="primer_nombre" value="{{ old('primer_nombre') }}" required autocomplete="given-name" maxlength="60" placeholder="Ej: María" class="campo"></div>
            <div><label class="block text-xs font-semibold uppercase text-gray-500 mb-1">Primer apellido</label>
                <input type="text" name="primer_apellido" value="{{ old('primer_apellido') }}" required autocomplete="family-name" maxlength="60" placeholder="Ej: López" class="campo"></div>
        </div>
        <div class="relative">
            <label class="block text-xs font-semibold uppercase text-gray-500 mb-1">Correo electrónico</label>
            <x-icono name="mail" class="absolute left-3 top-[30px] size-4 text-gray-400" />
            <input type="email" name="email" value="{{ old('email') }}" required autocomplete="email" inputmode="email" placeholder="Ej: maria.lopez@gmail.com" class="campo pl-9 pr-3">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="block text-xs font-semibold uppercase text-gray-500 mb-1">Contraseña (mín. 8)</label>
                <input type="password" name="password" id="regPass" required minlength="8" autocomplete="new-password" class="campo">
                <div class="h-1 rounded-full bg-gray-100 mt-1.5 overflow-hidden"><div id="regFuerza" class="h-full w-0 transition-all"></div></div>
                <p id="regFuerzaTxt" class="text-[11px] text-gray-400 mt-0.5">Use letras y números.</p></div>
            <div><label class="block text-xs font-semibold uppercase text-gray-500 mb-1">Repetir contraseña</label>
                <input type="password" name="password_confirmation" id="regPass2" required minlength="8" autocomplete="new-password" class="campo">
                <p id="regIgual" class="text-[11px] mt-0.5 h-4"></p></div>
        </div>
        <label class="flex items-start gap-2 text-sm text-gray-600">
            <input type="checkbox" name="acepto" value="1" class="casilla mt-1" @checked(old('acepto'))>
            <span>Leí y acepto los <a href="{{ route('legal.ver', 'terminos') }}" target="_blank" class="underline font-semibold text-[#0B3C74]">Términos y condiciones</a> y la <a href="{{ route('legal.ver', 'privacidad') }}" target="_blank" class="underline font-semibold text-[#0B3C74]">Política de privacidad</a>. Doy mi consentimiento para que mis datos se usen para crear mi CV y mis cartas. Tengo 18 años o más (o tengo entre 15 y 17 años y el permiso de mi madre, padre o representante legal).</span>
        </label>
        <button type="submit" class="w-full text-white font-semibold uppercase text-sm tracking-wide py-3 rounded-lg" style="background-color:#0B3C74;"
                onmouseover="this.style.backgroundColor='#C9971F'" onmouseout="this.style.backgroundColor='#0B3C74'" data-cargando="Creando su cuenta…">Crear cuenta</button>
        @include('partials.recaptcha', ['accion' => 'registro'])
    </form>
    <p class="text-center text-sm text-gray-500 mt-5">¿Ya tiene cuenta? <a href="{{ route('login') }}" class="font-semibold text-[#0B3C74] underline">Inicie sesión</a></p>
<script>
(function () {
    const canal=document.querySelectorAll('[name=canal]'), caja=document.getElementById('registro-telefono'), numero=document.getElementById('registro-numero'), codigo=document.getElementById('registro-codigo');
    const ayudas={whatsapp:'Le llega un mensaje de WhatsApp con el código y el botón «Copiar código».',telegram:'El número debe permitir localizar su cuenta de Telegram.'};
    function medio(){const v=document.querySelector('[name=canal]:checked')?.value||'correo', tel=v!=='correo';caja.hidden=!tel;numero.disabled=!tel;codigo.disabled=!tel;numero.required=tel;
        if(tel){document.getElementById('registro-tel-etq').textContent='Número de '+(v==='whatsapp'?'WhatsApp':'Telegram');document.getElementById('registro-tel-ayuda').textContent=ayudas[v]+' Confirmar este número no verifica el correo.';}}
    canal.forEach(c=>c.addEventListener('change',medio));medio();
    // El código de teléfono sigue al país del documento, hasta que la persona lo cambie a mano.
    const codPais={!! json_encode($codPais) !!}; let codigoTocado={{ old('telefono_codigo') ? 'true' : 'false' }};
    codigo.addEventListener('change',()=>{codigoTocado=true;});
    document.getElementById('regPais').addEventListener('change',e=>{const c=codPais[e.target.value];if(!codigoTocado&&c&&[...codigo.options].some(o=>o.value===c))codigo.value=c;});
    const p1 = document.getElementById('regPass'), p2 = document.getElementById('regPass2');
    const barra = document.getElementById('regFuerza'), txt = document.getElementById('regFuerzaTxt'), igual = document.getElementById('regIgual');
    function fuerza() {
        const v = p1.value; let n = 0;
        if (v.length >= 8) n++; if (v.length >= 12) n++; if (/[a-z]/.test(v) && /[A-Z]/.test(v)) n++; if (/\d/.test(v)) n++; if (/[^A-Za-z0-9]/.test(v)) n++;
        const niveles = [['0%', '#e5e7eb', 'Use letras y números.'], ['25%', '#ef4444', 'Muy débil'], ['45%', '#f59e0b', 'Débil'], ['65%', '#eab308', 'Aceptable'], ['85%', '#22c55e', 'Buena'], ['100%', '#16a34a', 'Muy buena']];
        const x = v ? niveles[Math.max(1, n)] : niveles[0];
        barra.style.width = x[0]; barra.style.background = x[1]; txt.textContent = v.length && v.length < 8 ? 'Mínimo 8 caracteres' : x[2];
        comparar();
    }
    function comparar() {
        if (!p2.value) { igual.textContent = ''; p2.setCustomValidity(''); return; }
        const ok = p1.value === p2.value;
        igual.textContent = ok ? 'Coinciden' : 'No coinciden'; igual.style.color = ok ? '#16a34a' : '#dc2626';
        p2.setCustomValidity(ok ? '' : 'Las contraseñas no coinciden.');
    }
    p1.addEventListener('input', fuerza); p2.addEventListener('input', comparar);
})();
</script>
</x-publico>
