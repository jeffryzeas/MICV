<x-layout titulo="Llaves de acceso" activo="perfil">
    <p class="mb-5 text-sm text-gray-500">Entre con la huella, el rostro o el PIN de su celular o computadora personal. El dispositivo verifica su identidad y el sistema guarda solo una clave pública. Conserve su contraseña para recuperar el acceso.</p>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <x-ui.panel title="Registrar este dispositivo" icon="fingerprint">
            <form id="jz-passkey-create" data-sin-cargando data-options="{{ route('passkeys.opciones') }}" data-save="{{ route('passkeys.crear') }}" class="space-y-4">
                @csrf
                <x-ui.field label="Nombre del dispositivo" for="pk-nombre">
                    <input id="pk-nombre" name="nombre" required maxlength="80" placeholder="Mi celular" class="campo">
                </x-ui.field>
                <x-ui.field label="Contraseña actual" for="pk-clave">
                    <input id="pk-clave" type="password" name="password" required autocomplete="current-password" class="campo">
                </x-ui.field>
                <x-ui.button type="submit" icon="key-round">Registrar llave de acceso</x-ui.button>
                <p id="jz-passkey-status" role="status" class="text-sm"></p>
            </form>
        </x-ui.panel>

        <x-ui.panel title="Dispositivos registrados" icon="smartphone">
            @forelse($llaves as $k)
                <div class="border-t border-gray-100 py-4 first:border-0 first:pt-0">
                    <p class="font-semibold text-azul-950">{{ $k->nombre }}</p>
                    <p class="text-xs text-gray-500">Último uso o registro: {{ $k->updated_at?->format('d/m/Y h:i a') }}</p>
                    <form method="POST" action="{{ route('passkeys.eliminar', $k->id) }}" class="mt-3 flex flex-wrap gap-2">
                        @csrf @method('DELETE')
                        <input type="password" name="password" required placeholder="Contraseña actual" autocomplete="current-password" class="campo max-w-xs">
                        <x-ui.button type="submit" variant="danger" icon="trash-2">Eliminar llave</x-ui.button>
                    </form>
                </div>
            @empty
                <p class="text-sm text-gray-500">Aún no ha registrado dispositivos.</p>
            @endforelse
        </x-ui.panel>
    </div>

    @push('scripts')<script src="{{ asset('js/passkeys.js') }}" defer></script>@endpush
</x-layout>
