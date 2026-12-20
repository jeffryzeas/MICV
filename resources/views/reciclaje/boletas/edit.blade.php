<x-reciclaje.pagina :titulo="'Editar boleta '.$boleta->numero" activo="rec-boletas">
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-blue-900 leading-tight">Editar Boleta {{ $boleta->numero }}</h2>
    </x-slot>
    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white rounded-xl shadow-sm p-6">
                <form action="{{ route('reciclaje.boletas.update', $boleta) }}" method="POST">
                    @csrf @method('PUT')
                    @include('reciclaje.boletas._form')
                </form>
            </div>
        </div>
    </div>
</x-reciclaje.pagina>
