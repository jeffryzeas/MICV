@props(['m', 'nino' => false, 't' => 'Foto de perfil'])
<div class="flex flex-wrap items-center gap-4" data-foto-campo>
    <div data-foto-vista class="grid size-24 shrink-0 place-items-center overflow-hidden rounded-full border-2 border-gray-300 bg-gray-50 text-gray-400">
        @if($m->exists && \App\Support\Archivos::existe($m->foto))<img src="{{ route($nino ? 'iglesia.ninos.foto' : 'iglesia.miembros.foto', $m) }}?v={{ $m->updated_at?->timestamp }}" alt="" class="size-full object-cover">@else<x-icono name="user-round" class="size-10" />@endif
    </div>
    <div><p class="label-campo">{{ $t }}</p><label class="btn btn-sec cursor-pointer"><x-icono name="camera" class="size-4" /><span>Elegir o tomar foto</span><input type="file" name="foto" accept="image/*" class="sr-only" data-foto-elegir></label>
        @if($m->exists && $m->foto)<label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" class="casilla" name="quitar_foto" value="1">Quitar la foto</label>@endif
        @error('foto')<p class="mt-1 text-xs font-semibold text-red-700">{{ $message }}</p>@enderror</div>
</div>
