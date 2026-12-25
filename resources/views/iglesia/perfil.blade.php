@php
    use App\Support\Iglesia;
    $pas = $p->pastor;
@endphp
<x-iglesia.pagina titulo="Datos de la iglesia" activo="igl-perfil" nota="Salen en los certificados, cartas, recibos y afiches.">
    <section class="ig-ficha">
        @if($pas)<x-iglesia.avatar :m="$pas" class="!size-24 !rounded-2xl text-3xl" />@else<span class="ig-ic !size-16 !rounded-2xl"><x-icono name="user-check" class="!size-8" /></span>@endif
        <div class="ig-n"><h2>{{ $pas?->nombreCompleto() ?? $p->pastor_nombre ?? 'Falta registrar al pastor' }}</h2><p>{{ $pas || $p->pastor_nombre ? $p->cargoPastor().' de la iglesia. Su nombre sale debajo de la raya para firmar.' : 'El sistema usa su nombre en los certificados, cartas y recibos.' }}</p>
            <div class="ig-atajos">@if($pas && Iglesia::puede('igl_miembros'))<x-ui.button :href="route('iglesia.miembros.show', $pas)" variant="secondary" icon="user">Ver su ficha</x-ui.button>@endif @if(Iglesia::puede('igl_miembros') && Iglesia::esJefe())<x-ui.button :href="route('iglesia.miembros.create', ['como' => 'pastor'])" :variant="$pas ? 'secondary' : 'primary'" icon="user-plus">{{ $pas ? 'Registrar a otro pastor' : 'Registrar al pastor' }}</x-ui.button>@endif</div></div>
    </section>
    <form method="POST" enctype="multipart/form-data" action="{{ route('iglesia.perfil.guardar') }}" class="ig-form">@csrf @method('PUT')
        <x-iglesia.seccion t="La iglesia" icono="church">
            <div class="w2 min-w-0"><p class="label-campo">Logo</p><div class="ig-foto" data-foto-campo><div class="ig-foto-v !bg-white" data-foto-vista>@if($u = $p->logoData())<img src="{{ $u }}" alt="" style="object-fit:contain">@else<x-icono name="church" class="size-10" />@endif</div><div><input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm" aria-label="Elegir logo"><p class="mt-2 text-xs text-gray-500">Queda mejor en PNG sin fondo.</p>@if($p->logo)<label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="quitar_logo" value="1" class="casilla">Quitar el logo</label>@endif @error('logo')<p class="mt-1 text-xs font-semibold text-red-700">{{ $message }}</p>@enderror</div></div></div>
            <x-iglesia.f n="nombre" t="Nombre de la iglesia" :v="$p->nombre" req class="w2" placeholder="Ej: Iglesia Monte Sion" />
            <x-iglesia.f n="denominacion" t="Misión a la que pertenece" :v="$p->denominacion" list="igl-mision" autocomplete="off" class="w2" placeholder="Ej: Iglesia de las Asambleas de Dios" /><datalist id="igl-mision">@foreach(Iglesia::MISIONES as $x)<option value="{{ $x }}">@endforeach</datalist>
            <x-iglesia.f n="presbiterio" t="Presbiterio o distrito" :v="$p->presbiterio" placeholder="Ej: Presbiterio Norte" nota="A quien se envían diezmos u ofrendas." /><x-iglesia.f n="personeria" t="Personería jurídica" :v="$p->personeria" placeholder="Ej: N.º 1234" />
            <x-iglesia.f n="lema" t="Lema o versículo" :v="$p->lema" class="w2" placeholder="Ej: Hasta aquí nos ayudó Jehová. 1 Samuel 7:12" />
        </x-iglesia.seccion>
        <x-iglesia.seccion t="Dónde está" icono="map-pin">
            <x-iglesia.f n="direccion" t="Dirección" :v="$p->direccion" class="w2" placeholder="Ej: del parque central 2 c. al norte" /><x-iglesia.f n="municipio" t="Municipio" :v="$p->municipio" placeholder="Ej: Estelí" /><x-iglesia.f n="departamento" t="Departamento" :v="$p->departamento" placeholder="Ej: Estelí" />
            <x-iglesia.f n="telefono" t="Teléfono" tipo="tel" :v="$p->telefono" placeholder="Ej: 2713 4455" /><x-iglesia.f n="correo" t="Correo" tipo="email" :v="$p->correo" placeholder="Ej: iglesia@correo.com" /><x-iglesia.f n="redes" t="Redes sociales" :v="$p->redes" placeholder="Ej: @iglesiamontesion" /><x-iglesia.f n="horarios" t="Horarios de culto" :v="$p->horarios" placeholder="Ej: domingos 9 am, miércoles 6 pm" />
        </x-iglesia.seccion>
        <x-iglesia.seccion t="Para los documentos" icono="file-text" nota="Nunca se pide foto de la firma: los documentos se imprimen con la raya y el nombre, y se firman a mano.">
            <x-iglesia.f n="secretario_nombre" t="Secretario o secretaria" :v="$p->secretario_nombre" placeholder="Ej: Rosa Elena Castro" /><x-iglesia.f n="moneda" t="Moneda principal" :v="$p->moneda" :op="collect(\App\Support\PosPaises::PAISES)->unique(0)->mapWithKeys(fn ($x) => [$x[0] => $x[0].' '.$x[1]])->all()" />
        </x-iglesia.seccion>
        <div class="ig-pie"><x-ui.button type="submit" icon="save">Guardar datos</x-ui.button></div>
    </form>
</x-iglesia.pagina>
