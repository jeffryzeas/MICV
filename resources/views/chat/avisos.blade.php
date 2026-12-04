<x-layout titulo="Notificaciones de SMS JZ" activo="chat">
    <p class="mb-5 text-sm text-gray-500">El aviso llega al chat privado de cada destinatario y suma en su contador de notificaciones. Se envía dentro del sistema, sin correo ni SMS.</p>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <x-ui.panel title="Publicar un aviso" icon="megaphone" class="lg:col-span-2">
            <form method="GET" class="toolbar">
                <label>Tipo de usuario
                    <select name="rol" class="campo">
                        <option value="">Todos</option>
                        @foreach(['cyber' => 'Personal de negocio', 'cliente' => 'Clientes', 'admin' => 'Administradores'] as $k => $v)
                            <option value="{{ $k }}" @selected(request('rol') === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Negocio
                    <select name="cyber" class="campo">
                        <option value="">Todos</option>
                        @foreach($cybers as $cy)
                            <option value="{{ $cy->id }}" @selected((string) request('cyber') === (string) $cy->id)>{{ $cy->nombre }}</option>
                        @endforeach
                    </select>
                </label>
                <x-ui.button type="submit" variant="secondary" icon="users">Ver destinatarios</x-ui.button>
            </form>

            <form method="POST" action="{{ route('admin.chat.avisos.enviar') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="rol" value="{{ request('rol') }}">
                <input type="hidden" name="cyber" value="{{ request('cyber') }}">
                <input type="hidden" name="clave" value="{{ $clave }}">
                <x-ui.field label="Mensaje" for="aviso-texto" error="texto">
                    <textarea id="aviso-texto" name="texto" rows="6" required maxlength="6000" class="campo">{{ old('texto') }}</textarea>
                </x-ui.field>
                <x-ui.button type="submit" icon="send" :disabled="$cantidad === 0 || $cantidad > 1000">
                    Publicar aviso para {{ $cantidad }} {{ $cantidad === 1 ? 'persona' : 'personas' }}
                </x-ui.button>
            </form>
        </x-ui.panel>

        <aside class="panel h-max">
            <p class="label-campo">Destinatarios activos</p>
            <p class="text-4xl font-bold text-azul-950 tabular-nums">{{ $cantidad }}</p>
            <p class="mt-2 text-sm text-gray-500">Solo cuentas con el chat habilitado. Máximo 1000 por aviso: si son más, elija un negocio o un tipo de usuario.</p>
        </aside>
    </div>
</x-layout>
