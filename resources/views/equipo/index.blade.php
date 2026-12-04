<x-layout titulo="Mi equipo" activo="equipo">
    <div class="page-heading">
        <p class="text-sm text-gray-500">Cajeros y empleados que trabajan en <b class="text-azul-950">{{ $cyber->nombre }}</b>, con sus permisos por módulo.</p>
        <x-ui.button :href="route('equipo.crear', ['cyber_id' => $cyber->id])" icon="user-plus">Crear cajero</x-ui.button>
    </div>

    @if($cybers->isNotEmpty())
        <form method="GET" class="toolbar">
            <label>Negocio
                <select name="cyber_id" onchange="this.form.submit()" class="campo">
                    @foreach($cybers as $cy)
                        <option value="{{ $cy->id }}" @selected($cy->id === $cyber->id)>{{ $cy->nombre }}</option>
                    @endforeach
                </select>
            </label>
        </form>
    @endif

    <div class="table-wrap">
        <table class="tabla">
            <thead>
                <tr><th>Nombre</th><th>Usuario</th><th>Estado</th><th class="text-right">Acciones</th></tr>
            </thead>
            <tbody>
            @forelse($usuarios as $usuario)
                <tr>
                    <td class="font-semibold text-azul-950">{{ $usuario->name }}</td>
                    <td class="font-mono text-xs">{{ $usuario->usuario }}</td>
                    <td>
                        <span @class(['inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold',
                            'bg-emerald-50 text-emerald-700' => $usuario->activo, 'bg-gray-100 text-gray-600' => !$usuario->activo])>
                            {{ $usuario->activo ? 'Activo' : 'Desactivado' }}
                        </span>
                    </td>
                    <td class="text-right">
                        <x-ui.button :href="route('equipo.editar', ['usuario' => $usuario, 'cyber_id' => $cyber->id])" variant="secondary" icon="shield-check">Editar y permisos</x-ui.button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-10 text-center text-gray-500">
                    <x-icono name="users" class="mx-auto mb-2 size-8 text-gray-400" />
                    Todavía no hay cajeros asignados.
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layout>
