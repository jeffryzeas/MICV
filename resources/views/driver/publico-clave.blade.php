<x-publico titulo="Archivo protegido">
    <div class="rounded-2xl bg-white p-6 shadow-xl">
        <div class="mb-4 flex items-center gap-3">
            <span class="inline-flex size-12 items-center justify-center rounded-xl bg-amber-50 text-amber-700"><x-icono name="lock" class="size-6" /></span>
            <div><h1 class="text-lg font-bold text-gray-900">Este enlace tiene contraseña</h1><p class="text-sm text-gray-500">Escríbala para ver el contenido.</p></div>
        </div>
        @if($error)<div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $error }}</div>@endif
        <form method="POST" action="{{ route('driver.publico.clave', $enlace->token) }}" class="space-y-4">
            @csrf
            <x-ui.field label="Contraseña" for="clave"><input class="campo" type="password" id="clave" name="clave" required autofocus autocomplete="current-password"></x-ui.field>
            <button class="btn btn-pri w-full"><x-icono name="lock-open" />Abrir</button>
        </form>
    </div>
</x-publico>
