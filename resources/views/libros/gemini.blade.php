<x-layout titulo="Conectar Gemini" activo="libros">
    @include('libros._cabecera', ['titulo' => 'Conectar Gemini (IA de Google)', 'sub' => 'Con la llave gratis de Google AI Studio la IA propone el índice, escribe capítulos y prepara los textos para Amazon.'])
    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_360px]">
        <x-form-panel titulo="Llave y modelo" icono="key-round">
            <form method="POST" action="{{ route('libros.gemini.guardar') }}" class="space-y-4">
                @csrf @method('PUT')
                <label class="label-campo">Llave de la API de Gemini
                    <input name="llave" type="password" autocomplete="off" class="campo mt-1.5" placeholder="{{ $tieneLlave ? '•••••••• (ya hay una guardada; escriba otra para cambiarla)' : 'Ej: AIzaSy…' }}">
                </label>
                @error('llave')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                <label class="label-campo">Modelo
                    <input name="modelo" value="{{ old('modelo', $modelo) }}" class="campo mt-1.5" placeholder="gemini-flash-lite-latest">
                    <span class="mt-1 block text-xs font-normal normal-case text-gray-500">«gemini-flash-lite-latest» tiene el límite gratis más alto. Si Google cambia los nombres, cópielo de Google AI Studio.</span>
                </label>
                @error('modelo')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                @if($tieneLlave)<label class="flex items-center gap-2 text-sm text-red-700"><input type="checkbox" name="quitar" value="1"> Quitar la llave guardada</label>@endif
                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit" icon="save">Guardar</x-ui.button>
                </div>
            </form>
            @if($tieneLlave)
                <form method="POST" action="{{ route('libros.gemini.probar') }}" class="mt-3">@csrf<button class="btn btn-sec"><x-icono name="zap" class="size-4" /> Probar conexión</button></form>
            @endif
        </x-form-panel>
        <x-form-panel titulo="Cómo sacar la llave gratis" icono="info">
            <ol class="list-decimal space-y-2 pl-5 text-sm text-gray-700">
                <li>Entre a <b>aistudio.google.com</b> con su cuenta de Google.</li>
                <li>Toque <b>Get API key</b> → <b>Create API key</b>.</li>
                <li>Copie la llave (empieza con «AIza») y péguela aquí.</li>
            </ol>
            <p class="mt-3 rounded-xl bg-amber-50 p-3 text-xs text-amber-900">En el plan gratis Google puede usar lo que se envía para mejorar sus productos y hay pocas solicitudes por minuto. El sistema espera solo y reintenta cuando se llega al límite. Para libros privados o mucho volumen, active la facturación en Google AI Studio.</p>
        </x-form-panel>
    </div>
</x-layout>
