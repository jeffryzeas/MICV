<x-reciclaje.pagina :titulo="'Nuevo certificado'" activo="rec-certificados">
    <x-slot name="header"><h2 class="font-semibold text-xl text-blue-900 leading-tight">Nuevo Certificado</h2></x-slot>
    <div class="py-8"><div class="max-w-4xl mx-auto sm:px-6 lg:px-8"><div class="bg-white rounded-xl shadow-sm p-6">
        <form action="{{ route('certificados.store') }}" method="POST">@csrf @include('reciclaje.certificados._form')</form>
    </div></div></div>
</x-reciclaje.pagina>
