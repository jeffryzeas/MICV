@php
    $p = $cliente->datosPais();
    $faltan = array_filter($pendientes, fn ($x) => !$x[1]);
    $siguiente = $faltan ? reset($faltan) : null;
    $radio = 34; $circ = 2 * M_PI * $radio; $dash = $circ * $avance / 100;
@endphp
<x-layout titulo="Mi panel" activo="mi-panel">
@if(auth()->user()->telegram_verificado_en && !auth()->user()->email_verified_at)<p class="border border-amber-200 bg-amber-50 text-amber-800 rounded-lg p-4 text-sm mb-5">Su número de Telegram está verificado. Para usar el correo y recuperar la contraseña por email, <a class="underline" href="{{ route('verificar.mostrar') }}">verifique también su correo</a>. Puede iniciar sesión con su usuario o el número de Telegram.</p>@endif

    {{-- Bienvenida + avance --}}
    <section class="bg-white rounded-lg border border-gray-200 p-5 mb-5">
        <div class="flex flex-wrap items-center gap-4">
            @if($cliente->tieneFoto())<img src="{{ route('clientes.foto',$cliente) }}" class="size-16 rounded-full object-cover" alt="Mi foto">@endif
            <div class="flex-1 min-w-0"><h1 class="text-lg font-semibold text-azul-950">{{ $cliente->nombreCompleto() }}</h1><p class="text-sm text-gray-500 mt-1">{{ $cliente->profesion ?: 'Complete su profesión u oficio' }}</p><p class="text-xs text-gray-500 mt-1">Nacionalidad: {{ $cliente->nacionalidad ?: 'Sin declarar' }} · Reside en: {{ $cliente->residenciaLegible() }}</p></div>
            <div class="text-sm text-gray-500">Perfil completado: <strong>{{ $avance }}%</strong></div>
            @if($siguiente)<x-ui.button :href="route('mi-cv.editar').'#'.$siguiente[2]" variant="secondary">Completar {{ mb_strtolower($siguiente[0]) }}</x-ui.button>@else<x-ui.button href="#generar-cv">Generar currículum</x-ui.button>@endif
        </div>
    </section>

    {{-- Lo que tiene y lo que falta --}}
    <section class="bg-white rounded-xl shadow p-4 sm:p-5 mb-5">
        <div class="flex items-center justify-between gap-2 mb-3">
            <h2 class="font-semibold text-azul-950 flex items-center gap-2"> Su CV paso a paso</h2>
            <span class="text-xs text-gray-500">{{ count($pendientes) - count($faltan) }} de {{ count($pendientes) }} listos</span>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach($pendientes as [$texto, $hecho, $ancla])
                <a href="{{ route('mi-cv.editar') }}#{{ $ancla }}" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold border transition-colors {{ $hecho ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-white border-gray-300 text-gray-600 hover:border-azul-800 hover:text-azul-800' }}">
                    <i data-lucide="{{ $hecho ? 'check-circle-2' : 'circle-dashed' }}" class="size-3.5"></i> {{ $texto }}
                </a>
            @endforeach
        </div>
    </section>

    {{-- Accesos rápidos --}}
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-3 sm:gap-4 mb-5">
        @foreach([
            [route('mi-cv.editar'), 'user-round-pen', 'Mis datos', 'Foto, documento, estudios…', 'bg-blue-50 text-azul-800'],
            ['#generar-cv', 'file-text', 'Mi CV en PDF', count(\App\Services\CvDatos::DISENOS) . ' diseños · ES / EN', 'bg-amber-50 text-amber-700'],
            [route('cartas.index'), 'mail', 'Mis cartas', 'Presentación, solicitud…', 'bg-emerald-50 text-emerald-700'],
            [route('tarjetas.mia'), 'contact', 'Mi tarjeta', '20 diseños · QR a WhatsApp', 'bg-violet-50 text-violet-700'],
            [route('mi-cuenta.mostrar'), 'shield-check', 'Mi cuenta', 'Privacidad y datos', 'bg-gray-100 text-gray-700'],
        ] as [$url, $icono, $titulo, $sub, $color])
            <a href="{{ $url }}" class="group bg-white rounded-xl shadow p-4 hover:shadow-lg hover:-translate-y-0.5 transition">
                <span class="size-11 rounded-xl {{ $color }} flex items-center justify-center mb-3 group-hover:scale-105 transition"><i data-lucide="{{ $icono }}" class="size-5"></i></span>
                <div class="font-semibold text-azul-950 leading-tight">{{ $titulo }}</div>
                <div class="text-xs text-gray-500 mt-0.5">{{ $sub }}</div>
            </a>
        @endforeach
    </div>

    @include('partials.generador-cv', ['cliente' => $cliente, 'cv' => $cv, 'paletas' => $paletas, 'cyberColores' => null])
</x-layout>
