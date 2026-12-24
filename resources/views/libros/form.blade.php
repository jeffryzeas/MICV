@php
    use App\Models\Libros\Libro;
    use App\Services\Libros\Kdp;
    $l = $libro; $nuevo = !$l->exists;
    $v = fn ($k, $def = null) => old($k, $l->{$k} ?? $def);
    $pc = old('palabras_clave', $l->palabras_clave ?? []); $cat = old('categorias', $l->categorias ?? []);
@endphp
<x-layout :titulo="$nuevo ? 'Nuevo libro' : 'Editar · '.$l->titulo" activo="libros">
    @include('libros._cabecera', ['titulo' => $nuevo ? 'Nuevo libro' : 'Datos del libro', 'sub' => 'Solo el título y el autor son obligatorios. Lo demás lo puede llenar después o pedírselo a la IA.'])

    @if($errors->any())<div class="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-700">Revise los campos marcados.</div>@endif

    <form method="POST" action="{{ $nuevo ? route('libros.guardar') : route('libros.actualizar', $l) }}" enctype="multipart/form-data" class="space-y-5 pb-24">
        @csrf @unless($nuevo) @method('PUT') @endunless

        <x-form-panel titulo="1. El libro" icono="book">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="label-campo sm:col-span-2">Título *<input name="titulo" required maxlength="200" value="{{ $v('titulo') }}" class="campo mt-1.5 text-lg" placeholder="Ej: Más allá de la luz"></label>
                @error('titulo')<p class="-mt-3 text-sm text-red-600 sm:col-span-2">{{ $message }}</p>@enderror
                <label class="label-campo sm:col-span-2">Subtítulo <span class="font-normal normal-case text-gray-400">(opcional; la IA lo puede proponer)</span><input name="subtitulo" maxlength="200" value="{{ $v('subtitulo') }}" class="campo mt-1.5" placeholder="Ej: Lo que las culturas y los testimonios cuentan sobre la vida después de la muerte"></label>
                <label class="label-campo">Nombre del autor *<input name="autor_nombre" required maxlength="100" value="{{ $v('autor_nombre') }}" class="campo mt-1.5" placeholder="Ej: Jeffry"><span class="mt-1 block text-xs font-normal normal-case text-gray-500">Puede usar un seudónimo.</span></label>
                <label class="label-campo">Apellidos<input name="autor_apellidos" maxlength="100" value="{{ $v('autor_apellidos') }}" class="campo mt-1.5" placeholder="Ej: Zeas"></label>
                <label class="label-campo">Tipo de libro
                    <select name="tipo" class="campo mt-1.5">@foreach(Libro::TIPOS as $k => $t)<option value="{{ $k }}" @selected($v('tipo') === $k)>{{ $t }}</option>@endforeach</select></label>
                <label class="label-campo">Idioma<select name="idioma" class="campo mt-1.5"><option value="es" @selected($v('idioma') === 'es')>Español</option><option value="en" @selected($v('idioma') === 'en')>Inglés</option></select></label>
                <label class="label-campo">Serie <span class="font-normal normal-case text-gray-400">(opcional)</span><input name="serie" maxlength="150" value="{{ $v('serie') }}" class="campo mt-1.5" placeholder="Ej: Grandes misterios"></label>
                <label class="label-campo">Edición <span class="font-normal normal-case text-gray-400">(opcional)</span><input name="edicion" maxlength="20" value="{{ $v('edicion') }}" class="campo mt-1.5" placeholder="Ej: 1"></label>
            </div>
        </x-form-panel>

        <x-form-panel titulo="2. La idea (para la IA)" icono="sparkles">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="label-campo sm:col-span-2">¿De qué trata?<textarea name="tema" rows="4" maxlength="3000" class="campo mt-1.5" placeholder="Ej: Un recorrido respetuoso por lo que distintas culturas, religiones y testimonios de experiencias cercanas a la muerte dicen sobre lo que hay después. Que dé esperanza y ayude a quien vive un duelo.">{{ $v('tema') }}</textarea></label>
                <label class="label-campo">¿Para quién es?<input name="publico" maxlength="200" value="{{ $v('publico') }}" class="campo mt-1.5" placeholder="Ej: adultos curiosos y personas en duelo"></label>
                <label class="label-campo">Tono<input name="tono" maxlength="100" value="{{ $v('tono') }}" class="campo mt-1.5" placeholder="Ej: cálido, sereno y esperanzador"></label>
            </div>
        </x-form-panel>

        <x-form-panel titulo="3. Libro impreso" icono="ruler">
            <div class="grid gap-4 sm:grid-cols-3">
                <label class="label-campo">Tamaño<select name="tamano" class="campo mt-1.5">@foreach(Kdp::TAMANOS as $k => $t)<option value="{{ $k }}" @selected($v('tamano') === $k)>{{ $t[2] }}</option>@endforeach</select></label>
                <label class="label-campo">Papel<select name="papel" class="campo mt-1.5"><option value="crema" @selected($v('papel') === 'crema')>Crema (novelas y lectura)</option><option value="blanco" @selected($v('papel') === 'blanco')>Blanco (guías e imágenes)</option></select><span class="mt-1 block text-xs font-normal normal-case text-gray-500">Debe elegir lo mismo en Amazon: cambia el ancho del lomo.</span></label>
                <label class="label-campo">Tipografía<select name="tipografia" class="campo mt-1.5">@foreach(Libro::TIPOGRAFIAS as $k => [$n, $d])<option value="{{ $k }}" @selected($v('tipografia') === $k)>{{ $n }} — {{ $d }}</option>@endforeach</select></label>
            </div>
        </x-form-panel>

        <x-form-panel titulo="4. Portada" icono="image">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                @foreach(Libro::PLANTILLAS_PORTADA as $k => $t)
                    <label class="cursor-pointer">
                        <input type="radio" name="portada_plantilla" value="{{ $k }}" class="peer sr-only" @checked($v('portada_plantilla') === $k)>
                        <span class="block rounded-xl p-2 ring-1 ring-gray-200 peer-checked:ring-2 peer-checked:ring-azul-800">
                            <span class="block aspect-[2/3] rounded-lg" style="background:{{ ['mistico' => 'radial-gradient(circle at 50% 60%,#e8c26a,#3b2a7a 40%,#0b1026)', 'clasico' => 'linear-gradient(#5a1a1a,#5a1a1a) padding-box,linear-gradient(#d4af37,#d4af37) border-box;border:3px solid transparent', 'moderno' => 'linear-gradient(#0B3C74 62%,#C9971F 62%)', 'minimal' => 'radial-gradient(circle at 50% 66%,transparent 22%,#b45309 23%,transparent 24%),#f7f4ee', 'foto' => 'linear-gradient(transparent 50%,rgba(0,0,0,.6)),url(data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 2 3"><rect width="2" height="3" fill="#7aa6c2"/><circle cx="1.4" cy=".8" r=".35" fill="#ffe59e"/><path d="M0 2.2 .8 1.4 1.4 2 2 1.6V3H0z" fill="#3c6e47"/></svg>').') center/cover'][$k] }}"></span>
                            <span class="mt-1.5 block text-center text-xs font-semibold text-gray-700">{{ $t }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <label class="label-campo">Color principal<input type="color" name="portada_color1" value="{{ $v('portada_color1') }}" class="mt-1.5 h-11 w-full cursor-pointer rounded-lg border border-gray-300"></label>
                <label class="label-campo">Color de acento<input type="color" name="portada_color2" value="{{ $v('portada_color2') }}" class="mt-1.5 h-11 w-full cursor-pointer rounded-lg border border-gray-300"></label>
                <label class="label-campo">Imagen <span class="font-normal normal-case text-gray-400">(opcional, alta resolución)</span><input type="file" name="imagen" accept="image/*" class="mt-1.5 block w-full text-sm">
                    <span class="mt-1 block text-xs font-normal normal-case text-gray-500">Para «Foto a página completa» use al menos 1800 × 2700 px. Use solo imágenes suyas o con licencia.</span></label>
                @if($l->portada_imagen)<label class="flex items-center gap-2 text-sm text-red-700 sm:col-span-3"><input type="checkbox" name="quitar_imagen" value="1"> Quitar la imagen actual</label>@endif
            </div>
        </x-form-panel>

        <x-form-panel titulo="5. Páginas especiales" icono="file-text">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="label-campo">Dedicatoria<textarea name="dedicatoria" rows="3" maxlength="600" class="campo mt-1.5" placeholder="Ej: A quienes se fueron antes, y siguen enseñándonos a vivir.">{{ $v('dedicatoria') }}</textarea></label>
                <label class="label-campo">Frase de apertura (epígrafe)<textarea name="epigrafe" rows="3" maxlength="600" class="campo mt-1.5" placeholder="Ej: «La muerte no es lo contrario de la vida, sino parte de ella.»">{{ $v('epigrafe') }}</textarea></label>
                <label class="label-campo">Agradecimientos<textarea name="agradecimientos" rows="4" maxlength="8000" class="campo mt-1.5" placeholder="Ej: Gracias a mi familia por…">{{ $v('agradecimientos') }}</textarea></label>
                <label class="label-campo">Sobre el autor<textarea name="sobre_autor" rows="4" maxlength="4000" class="campo mt-1.5" placeholder="Ej: Jeffry Zeas es escritor costarricense apasionado por las grandes preguntas de la vida…">{{ $v('sobre_autor') }}</textarea></label>
            </div>
        </x-form-panel>

        <x-form-panel titulo="6. Para la página de Amazon" icono="shopping-cart" id="amazon">
            <p class="mb-3 text-sm text-gray-500">Esto no va dentro del libro: es lo que se copia en el formulario de KDP. La IA lo puede llenar desde la pantalla del libro.</p>
            <div class="grid gap-4">
                <label class="label-campo">Descripción <span class="font-normal normal-case text-gray-400">(hasta 4000 caracteres; acepta &lt;b&gt;, &lt;i&gt;, &lt;br&gt;)</span><textarea name="descripcion" rows="6" maxlength="4000" class="campo mt-1.5" placeholder="Ej: ¿Qué hay después de la muerte? Desde los antiguos egipcios hasta los testimonios modernos…">{{ $v('descripcion') }}</textarea></label>
                <label class="label-campo">Texto de la contraportada<textarea name="contraportada" rows="3" maxlength="1500" class="campo mt-1.5" placeholder="Ej: Un viaje respetuoso por las creencias y testimonios sobre lo que viene después…">{{ $v('contraportada') }}</textarea></label>
                <div><span class="label-campo">7 palabras clave</span>
                    <div class="mt-1.5 grid gap-2 sm:grid-cols-2">@for($i = 0; $i < 7; $i++)<input name="palabras_clave[]" maxlength="50" value="{{ $pc[$i] ?? '' }}" class="campo" placeholder="{{ ['Ej: vida después de la muerte', 'Ej: experiencias cercanas a la muerte', 'Ej: libro para el duelo', 'Ej: espiritualidad y esperanza', 'Ej: creencias sobre el más allá', 'Ej: testimonios reales', 'Ej: misterios del alma'][$i] }}">@endfor</div></div>
                <div><span class="label-campo">Categorías sugeridas (para elegirlas en Amazon)</span>
                    <div class="mt-1.5 grid gap-2 sm:grid-cols-3">@for($i = 0; $i < 3; $i++)<input name="categorias[]" maxlength="150" value="{{ $cat[$i] ?? '' }}" class="campo" placeholder="{{ ['Ej: Religión y espiritualidad > Muerte', 'Ej: Cuerpo, mente y espíritu > Parapsicología', 'Ej: Autoayuda > Duelo'][$i] }}">@endfor</div></div>
                <label class="label-campo sm:max-w-sm">ISBN de la tapa blanda <span class="font-normal normal-case text-gray-400">(el que le da Amazon)</span><input name="isbn" maxlength="30" value="{{ $v('isbn') }}" inputmode="numeric" class="campo mt-1.5" placeholder="Ej: 9798156283194">
                    <span class="mt-1 block text-xs font-normal normal-case text-gray-500">Solo sale en su «Libro completo (PDF para leer)», en la página legal y con código de barras. En los archivos que sube a Amazon no va: Amazon lo pone.</span></label>
                @error('isbn')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
        </x-form-panel>

        <div class="fixed inset-x-0 bottom-0 z-20 border-t border-gray-200 bg-white/95 px-4 py-3 backdrop-blur lg:left-64">
            <div class="mx-auto flex max-w-5xl items-center justify-end gap-2">
                <a href="{{ $nuevo ? route('libros.index') : route('libros.ver', $l) }}" class="btn btn-sec">Cancelar</a>
                <x-ui.button type="submit" icon="save">{{ $nuevo ? 'Crear libro' : 'Guardar' }}</x-ui.button>
            </div>
        </div>
    </form>
</x-layout>
