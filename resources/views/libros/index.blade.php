<x-layout titulo="Libros KDP" activo="libros">
    @component('libros._cabecera', ['titulo' => 'Mis libros', 'sub' => 'Escriba con IA o pegue su texto. El sistema arma el PDF del interior, la portada con lomo y el EPUB, listos para subir a Amazon.'])
        @slot('acciones')
            <a href="{{ route('libros.gemini') }}" class="inline-flex items-center gap-2 rounded-xl bg-white/10 px-4 py-2.5 text-sm font-semibold ring-1 ring-white/20 hover:bg-white/20"><x-icono name="sparkles" class="size-4 text-[#e8c26a]" /> {{ $gemini ? 'Gemini conectado' : 'Conectar Gemini' }}</a>
            <a href="{{ route('libros.crear') }}" class="inline-flex items-center gap-2 rounded-xl bg-[#e8c26a] px-4 py-2.5 text-sm font-bold text-[#1b1240] hover:brightness-105"><x-icono name="plus" class="size-4" /> Nuevo libro</a>
        @endslot
    @endcomponent

    @if(!$gemini)
        <div class="mb-5 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">
            <b>Para escribir con IA, conecte Gemini (gratis).</b> También puede pegar texto escrito con otra IA o por usted, sin conectar nada.
            <a href="{{ route('libros.gemini') }}" class="font-semibold underline">Conectar ahora →</a>
        </div>
    @endif

    <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
        @forelse($libros as $l)
            <a href="{{ route('libros.ver', $l) }}" class="group overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-900/5 transition hover:-translate-y-0.5 hover:shadow-lg">
                <div class="relative aspect-[2/3] bg-gray-100">
                    @if($l->archivo('portada_jpg'))
                        <img src="{{ route('libros.descargar', [$l, 'portada_jpg']) }}?v={{ $l->armado_en?->timestamp }}" alt="Portada de {{ $l->titulo }}" loading="lazy" class="h-full w-full object-cover">
                    @else
                        <div class="flex h-full flex-col items-center justify-center gap-2 p-4 text-center" style="background:linear-gradient(160deg,{{ $l->portada_color1 }},#0b1026)">
                            <span class="text-lg font-bold leading-tight" style="color:{{ $l->portada_color2 }}">{{ $l->titulo }}</span>
                            <span class="text-xs text-white/70">{{ $l->autor() }}</span>
                        </div>
                    @endif
                    <span class="absolute left-2 top-2 rounded-full px-2.5 py-1 text-[11px] font-bold {{ ['listo' => 'bg-emerald-600 text-white', 'armando' => 'bg-amber-500 text-white', 'error' => 'bg-red-600 text-white'][$l->estado] ?? 'bg-white/90 text-gray-700' }}">{{ ['listo' => 'Listo para Amazon', 'armando' => 'Armando…', 'error' => 'Con error'][$l->estado] ?? 'Borrador' }}</span>
                </div>
                <div class="p-3">
                    <p class="line-clamp-2 font-semibold leading-snug text-gray-900">{{ $l->titulo }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ \App\Models\Libros\Libro::TIPOS[$l->tipo] ?? '' }} · {{ $l->capitulos_count }} cap. · {{ number_format((int) $l->capitulos_sum_palabras) }} palabras @if($l->paginas)· {{ $l->paginas }} págs.@endif</p>
                </div>
            </a>
        @empty
            <div class="col-span-full rounded-2xl bg-white p-10 text-center ring-1 ring-gray-900/5">
                <x-icono name="book-open" class="mx-auto size-12 text-gray-300" />
                <p class="mt-3 font-semibold text-gray-700">Todavía no tiene libros.</p>
                <p class="text-sm text-gray-500">Empiece con una idea: la IA le propone el índice y escribe los capítulos.</p>
                <a href="{{ route('libros.crear') }}" class="mt-4 inline-flex items-center gap-2 rounded-xl bg-azul-800 px-5 py-2.5 text-sm font-bold text-white"><x-icono name="plus" class="size-4" /> Crear mi primer libro</a>
            </div>
        @endforelse
    </div>
    <div class="mt-6">{{ $libros->links() }}</div>
</x-layout>
