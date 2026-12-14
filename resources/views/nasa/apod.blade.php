<x-layout titulo="Foto astronómica del día · NASA" activo="nasa">
<div class="nasa" data-nasa="apod" data-api="{{ url('nasa/api') }}" data-base="{{ url('nasa') }}">
    @include('nasa._marco', ['titulo' => 'Foto astronómica del día', 'subtitulo' => 'Una imagen del universo cada día desde el 16 de junio de 1995, explicada por astrónomos.'])
    <div class="nasa-barra">
        <button type="button" id="apod-ant" class="nasa-btn" aria-label="Día anterior"><x-icono name="chevron-left" class="size-4"/>Anterior</button>
        <label>Fecha<input type="date" id="apod-fecha" class="nasa-campo" min="{{ $primera }}"></label>
        <button type="button" id="apod-sig" class="nasa-btn" aria-label="Día siguiente">Siguiente<x-icono name="chevron-right" class="size-4"/></button>
        <button type="button" id="apod-hoy" class="nasa-btn">Hoy</button>
        <button type="button" id="apod-azar" class="nasa-btn pri"><x-icono name="shuffle" class="size-4"/>Sorpréndame</button>
    </div>
    <div id="apod-hero" class="mb-8 scroll-mt-20"></div>

    <section class="nasa-panel">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h2 class="!mb-0"><x-icono name="calendar-range" class="size-5"/>Archivo</h2>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="nasa-btn chico activo" data-apod-modo="lista">Recientes</button>
                <button type="button" class="nasa-btn chico" data-apod-modo="rango">Por fechas</button>
                <button type="button" class="nasa-btn chico" data-apod-modo="buscar">Buscar</button>
            </div>
        </div>
        <div class="nasa-barra" data-apod-panel="rango" hidden>
            <label>Desde<input type="date" id="apod-desde" class="nasa-campo" min="{{ $primera }}"></label>
            <label>Hasta<input type="date" id="apod-hasta" class="nasa-campo" min="{{ $primera }}"></label>
            <button type="button" id="apod-rango-ir" class="nasa-btn pri">Ver fotos</button>
        </div>
        <form class="nasa-barra" data-apod-panel="buscar" id="apod-buscar-form" hidden>
            <label class="min-w-[220px] flex-1">Palabra (en inglés: galaxy, moon, aurora…)<input type="search" id="apod-q" class="nasa-campo w-full" maxlength="80" required></label>
            <button class="nasa-btn pri">Buscar</button>
        </form>
        <div id="apod-archivo"></div>
    </section>
</div>
@include('nasa._js')
</x-layout>
