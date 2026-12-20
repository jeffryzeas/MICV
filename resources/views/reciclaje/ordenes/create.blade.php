<x-reciclaje.pagina :titulo="'Nueva orden de trabajo'" activo="rec-ordenes">
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-blue-900 leading-tight">Nueva Orden de Trabajo</h2>
    </x-slot>
    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white rounded-xl shadow-sm p-6">
                <form action="{{ route('ordenes.store') }}" method="POST">
                    @csrf
                    @include('reciclaje.ordenes._form')
                </form>
            </div>
        </div>
    </div>
</x-reciclaje.pagina>
