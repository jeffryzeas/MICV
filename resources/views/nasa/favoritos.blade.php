<x-layout titulo="Mis favoritos · NASA" activo="nasa">
<div class="nasa" data-nasa="favoritos" data-api="{{ url('nasa/api') }}" data-base="{{ url('nasa') }}">
    @include('nasa._marco', ['titulo' => 'Mis favoritos', 'subtitulo' => 'Lo que guardó con la estrella en cualquier sección.'])
    @php
        $nombres = ['apod' => 'Foto del día', 'imagen' => 'Biblioteca', 'asteroide' => 'Asteroide', 'epic' => 'La Tierra (EPIC)', 'evento' => 'Evento natural', 'exoplaneta' => 'Exoplaneta'];
        $iconos = ['apod' => 'sparkles', 'imagen' => 'library', 'asteroide' => 'orbit', 'epic' => 'earth', 'evento' => 'triangle-alert', 'exoplaneta' => 'globe'];
    @endphp
    @if($favoritos->isEmpty())
        <div class="nasa-panel grid place-items-center gap-3 py-16 text-center">
            <x-icono name="star" class="size-10 text-oro-500"/>
            <p class="text-lg font-semibold text-white">Todavía no tiene favoritos</p>
            <p class="nasa-sub max-w-md">Toque la estrella sobre cualquier foto, asteroide o planeta para guardarlo aquí.</p>
            <a href="{{ route('nasa.apod') }}" class="nasa-btn pri">Ver la foto de hoy</a>
        </div>
    @else
        <div class="nasa-galeria">
            @foreach($favoritos as $f)
                @php
                    $destino = match ($f->tipo) {
                        'apod' => route('nasa.apod', ['fecha' => $f->datos['fecha'] ?? null]),
                        default => $f->enlace ?: route('nasa.index'),
                    };
                    $externo = !str_starts_with($destino, url('/'));
                    $quitar = json_encode(['tipo' => $f->tipo, 'ref' => $f->ref, 'titulo' => $f->titulo]);
                @endphp
                <div class="relative" data-fav>
                    <a href="{{ $destino }}" class="nasa-tarjeta block" @if($externo) target="_blank" rel="noopener" @endif>
                        <div class="nasa-tarjeta-img">
                            @if($f->imagen)<img src="{{ $f->imagen }}" alt="" loading="lazy">
                            @else<div class="grid size-full place-items-center text-oro-500"><x-icono :name="$iconos[$f->tipo] ?? 'star'" class="size-10"/></div>@endif
                        </div>
                        <div class="nasa-tarjeta-txt"><strong>{{ $f->titulo }}</strong><small>{{ $nombres[$f->tipo] ?? $f->tipo }} · guardado {{ $f->created_at->diffForHumans() }}</small></div>
                    </a>
                    <button type="button" class="nasa-fav si" data-fav-quitar="{{ $quitar }}" title="Quitar de favoritos" aria-label="Quitar de favoritos"><x-icono name="star" class="size-4"/></button>
                </div>
            @endforeach
        </div>
    @endif
</div>
@include('nasa._js')
</x-layout>
