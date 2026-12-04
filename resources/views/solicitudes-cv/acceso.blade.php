<x-publico titulo="Preparar mi currículum" ancho="max-w-lg">
    <div class="text-center"><x-icono name="file-user" class="size-10 text-azul-800 mx-auto" />
        <h2 class="text-2xl font-bold text-azul-950 mt-3">Preparemos su currículum</h2>
        <p class="text-gray-600 mt-3">Elija su diseño, complete los datos paso a paso y envíelos a
            {{ $s->cyber?->nombre ?? 'la administración' }} para revisión.</p>
    </div>
    <ol class="my-6 space-y-3 text-sm text-gray-600">
        <li>1. Elija un diseño con vista previa en grande.</li>
        <li>2. Cuéntenos sobre su formación y experiencia.</li>
        <li>3. Revise y envíe. El negocio confirmará los detalles con usted.</li>
    </ol>
    <p class="text-xs text-gray-500 mb-5">Este enlace es personal, permite un envío y vence el
        {{ $s->vence_en->timezone('America/Costa_Rica')->format('d/m/Y h:i A') }} (Costa Rica). Sus datos no se publican.</p>
    <form method="POST" action="{{ route('cv-enlace.entrar', $token) }}">@csrf @include('partials.antibot')
        @include('partials.recaptcha', ['accion' => 'cv_enlace'])<button class="btn btn-pri w-full" type="submit">Comenzar mi currículum <x-icono name="arrow-right" class="size-4" /></button></form>
    <p class="mt-4 text-xs text-gray-500">Protegido por reCAPTCHA. La verificación requiere conexión con Google.</p>
</x-publico>
