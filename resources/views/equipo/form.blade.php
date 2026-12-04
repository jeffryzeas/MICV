@php
    $volver = route('equipo.index', ['cyber_id' => $cyber->id]);
    $accion = $usuario->exists
        ? route('equipo.actualizar', ['usuario' => $usuario, 'cyber_id' => $cyber->id])
        : route('equipo.guardar', ['cyber_id' => $cyber->id]);
@endphp
<x-layout :titulo="$usuario->exists ? 'Editar usuario del negocio' : 'Crear usuario del negocio'" activo="equipo">
    <div class="page-heading">
        <p class="break-words text-sm text-gray-500">Negocio: <b class="text-azul-950">{{ $cyber->nombre }}</b></p>
        <x-ui.button :href="$volver" variant="secondary" icon="arrow-left">Volver al equipo</x-ui.button>
    </div>

    <x-ui.panel title="Datos de acceso" icon="user-round" description="Configure la cuenta y sus permisos por módulo.">
        <form method="POST" action="{{ $accion }}">
            @csrf
            @if($usuario->exists) @method('PUT') @endif

            <div class="form-grid">
                @foreach(['name' => 'Nombre completo', 'usuario' => 'Usuario de acceso', 'email' => 'Correo'] as $campo => $etiqueta)
                    <label>{{ $etiqueta }}
                        <input class="campo" required type="{{ $campo === 'email' ? 'email' : 'text' }}" name="{{ $campo }}" value="{{ old($campo, $usuario->$campo) }}">
                    </label>
                @endforeach

                @if(auth()->user()->esAdmin())
                    <label>Encargado
                        <select required name="encargado_id" class="campo">
                            <option value="">Seleccione un encargado</option>
                            @foreach($encargados as $enc)
                                <option value="{{ $enc->id }}" @selected(old('encargado_id', $usuario->encargado_id) == $enc->id)>{{ $enc->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif

                <label>{{ $usuario->exists ? 'Nueva contraseña (opcional)' : 'Contraseña' }}
                    <input class="campo" type="password" name="password" minlength="8" autocomplete="new-password" @required(!$usuario->exists)>
                </label>
                <label>Repetir contraseña
                    <input class="campo" type="password" name="password_confirmation" autocomplete="new-password">
                </label>
            </div>

            <label class="mt-5 flex items-center gap-2 text-sm">
                <input type="hidden" name="activo" value="0">
                <input class="casilla" type="checkbox" name="activo" value="1" @checked(old('activo', $usuario->activo))>
                Cuenta activa
            </label>

            @include('partials.permisos-selector', ['esPersonal' => true])

            <div class="mt-6 flex flex-wrap justify-end gap-3 border-t border-gray-200 pt-5">
                <x-ui.button :href="$volver" variant="secondary">Cancelar</x-ui.button>
                <x-ui.button type="submit" icon="save">Guardar usuario</x-ui.button>
            </div>
        </form>
    </x-ui.panel>
</x-layout>
