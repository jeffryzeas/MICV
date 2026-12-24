{{-- Cabecera del módulo de libros --}}
<div class="relative mb-5 overflow-hidden rounded-2xl bg-gradient-to-br from-[#1b1240] via-[#2b1d63] to-[#0b1026] p-5 text-white sm:p-6">
    <div class="pointer-events-none absolute -right-10 -top-14 size-56 rounded-full bg-[#e8c26a]/25 blur-3xl"></div>
    <div class="relative flex flex-wrap items-center gap-4">
        <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-white/10 ring-1 ring-white/20"><x-icono name="book-open" class="size-6 text-[#e8c26a]" /></span>
        <div class="min-w-0 flex-1">
            <p class="text-xs font-bold uppercase tracking-[.18em] text-[#e8c26a]">Libros para Amazon KDP</p>
            <h1 class="text-xl font-extrabold sm:text-2xl">{{ $titulo }}</h1>
            @isset($sub)<p class="mt-0.5 text-sm text-white/75">{{ $sub }}</p>@endisset
        </div>
        <div class="flex flex-wrap gap-2">{{ $acciones ?? '' }}</div>
    </div>
</div>
