<x-reciclaje.pagina titulo="Editar personal" activo="rec-personal">
    <x-slot name="header">
        <div class="flex items-center gap-2"><i data-lucide="pencil" class="size-5 text-azul-800"></i><div><h2 class="text-xl font-bold text-azul-950">Editar personal</h2><p class="text-xs text-gray-500 mt-0.5">{{ $persona->nombre }}</p></div></div>
    </x-slot>
    <div class="max-w-4xl mx-auto"><div class="bg-white rounded-xl shadow p-6"><form action="{{ route('reciclaje.personal.update', $persona) }}" method="POST">@csrf @method('PUT') @include('reciclaje.personal._form')</form></div></div>
</x-reciclaje.pagina>
