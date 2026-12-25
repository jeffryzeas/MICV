@props(['m', 'nino' => false])
{{-- Foto grande de la ficha: se toca la cámara, se elige y queda guardada. --}}
<form method="POST" enctype="multipart/form-data" action="{{ route($nino ? 'iglesia.ninos.foto.guardar' : 'iglesia.miembros.foto.guardar', $m) }}" class="ig-avatar" data-foto-campo data-foto-enviar>@csrf
    <x-iglesia.avatar :m="$m" :nino="$nino" />
    <label title="Cambiar la foto"><x-icono name="camera" class="size-5" /><span class="sr-only">Cambiar la foto</span><input type="file" accept="image/*" class="sr-only" data-foto-elegir></label>
    <input type="file" name="foto" class="hidden" data-foto-final tabindex="-1" aria-hidden="true">
</form>
