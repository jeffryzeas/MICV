<x-reciclaje.pagina titulo="Editar pintura" activo="rec-pinturas">
    <x-slot name="header"><div class="flex items-center gap-2"><i data-lucide="pencil" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Editar pintura</h2></div></x-slot>
    <div class="max-w-3xl mx-auto"><div class="bg-white rounded-xl shadow p-6"><form action="{{ route('reciclaje.pinturas.update', $pintura) }}" method="POST">@csrf @method('PUT') @include('reciclaje.pinturas._form')</form></div></div>
</x-reciclaje.pagina>
