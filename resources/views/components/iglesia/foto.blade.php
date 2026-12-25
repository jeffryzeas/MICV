@props(['m', 'ruta' => 'iglesia.miembros.foto', 't' => 'Foto de perfil', 'nombre' => 'foto', 'icono' => 'user-round'])
{{-- Tomar la foto con la cámara, elegirla o arrastrarla. Se achica en el teléfono antes de subir. --}}
<div class="min-w-0">
    <p class="label-campo">{{ $t }}</p>
    <div class="ig-foto" data-foto-campo>
        <div class="ig-foto-v" data-foto-vista>@if($m->exists && \App\Support\Archivos::existe($m->{$nombre}))<img src="{{ route($ruta, $m) }}?v={{ $m->updated_at?->timestamp }}" alt="">@else<x-icono :name="$icono" class="size-10" />@endif</div>
        <div class="min-w-0">
            <div class="ig-foto-b">
                <label class="btn btn-pri"><x-icono name="camera" class="size-4" /><span>Tomar foto</span><input type="file" accept="image/*" capture="environment" class="sr-only" data-foto-elegir></label>
                <label class="btn btn-sec"><x-icono name="images" class="size-4" /><span>Elegir foto</span><input type="file" accept="image/*" class="sr-only" data-foto-elegir></label>
            </div>
            <input type="file" name="{{ $nombre }}" class="hidden" data-foto-final tabindex="-1" aria-hidden="true">
            <p class="mt-2 text-xs text-gray-500">También puede arrastrarla aquí.</p>
            @if($m->exists && $m->{$nombre})<label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" class="casilla" name="quitar_{{ $nombre }}" value="1">Quitar la foto</label>@endif
            @error($nombre)<p class="mt-1 text-xs font-semibold text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
        </div>
    </div>
</div>
