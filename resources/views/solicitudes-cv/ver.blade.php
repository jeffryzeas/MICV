<x-layout titulo="Detalle de solicitud de CV" activo="solicitudes-cv">
<header class="flex flex-wrap items-start justify-between gap-4 mb-5"><div><h2 class="text-xl font-semibold text-azul-950">{{ $s->etiqueta }}</h2><p class="text-sm text-gray-500 mt-2">{{ $s->estado() }} · {{ $s->cyber?->nombre??'Administración' }}</p>@if($s->recibido_en)<p class="text-sm text-gray-500 mt-1">Recibida el {{ $s->recibido_en->timezone('America/Costa_Rica')->format('d/m/Y h:i A') }}</p>@endif</div><x-ui.button :href="route('solicitudes-cv.recibidas')" variant="secondary" icon="arrow-left">Bandeja de recibidas</x-ui.button></header>
@if($s->abierto())
<x-form-panel titulo="El enlace está esperando datos" icono="link"><p class="text-sm text-gray-600 mb-4">La persona debe abrir este formulario, completar los pasos y pulsar Enviar para revisión. Después encontrará su información en la bandeja Recibidas.</p><label class="label-campo" for="solicitud-url">Enlace personal para compartir</label><input class="campo mt-2" id="solicitud-url" readonly value="{{ route('cv-enlace.abrir',$s->token) }}" onclick="this.select()"><div class="flex flex-wrap gap-3 mt-4"><x-ui.button :href="route('cv-enlace.abrir',$s->token)" icon="external-link" target="_blank" rel="noopener noreferrer">Abrir formulario</x-ui.button><x-ui.button :href="route('solicitudes-cv.index')" variant="secondary">Volver a enlaces</x-ui.button></div></x-form-panel>
@elseif($s->atendida_en)
<x-form-panel titulo="Solicitud guardada" icono="circle-check"><p class="text-sm text-gray-600">La información ya se incorporó a la ficha del cliente.</p>@if($s->cliente_id && auth()->user()->tienePermiso('clientes.ver'))<div class="mt-4"><x-ui.button :href="route('clientes.show',$s->cliente_id)" icon="user-round">Ver ficha del cliente</x-ui.button></div>@endif</x-form-panel>
@elseif($s->descartada_en)
<x-form-panel titulo="Solicitud descartada" icono="archive"><p class="text-sm text-gray-600">Los datos recibidos se eliminaron al descartar la solicitud. El registro se conserva para control.</p></x-form-panel>
@elseif($s->recibido_en)
<div class="flex flex-wrap items-center gap-3 mb-5">@if(auth()->user()->tienePermiso('clientes.editar'))<x-ui.button :href="route('clientes.create',['solicitud_cv'=>$s->id])" icon="file-pen-line">Revisar y guardar como cliente</x-ui.button>@else<p class="text-sm text-gray-500">Puede consultar lo recibido. Un usuario con permiso para crear clientes podrá revisar y guardar la ficha.</p>@endif<x-ui.button :href="route('solicitudes-cv.recibidas')" variant="secondary">Volver a recibidas</x-ui.button></div>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
<aside class="space-y-5"><x-form-panel titulo="Diseño sugerido" icono="layout-template"><p class="mb-2 text-xs text-gray-500">La persona solo envía sus datos; usted elige el diseño al generar el CV.</p><p class="font-semibold text-azul-950 mb-3">{{ \App\Services\CvDatos::DISENOS[$s->diseno]??'Diseño de currículum' }}</p>@if(isset(\App\Services\CvDatos::DISENOS[$s->diseno]))<img class="w-full max-w-xs mx-auto border border-gray-200 rounded-lg" src="{{ asset('images/cv/'.$s->diseno.'.png') }}" alt="Ejemplo del diseño sugerido">@endif<p class="text-sm text-gray-500 mt-3">Idioma: {{ $s->idioma==='en'?'Inglés':'Español' }} · {{ \App\Models\Configuracion::PALETAS_PRO[$s->paleta]['nombre']??$s->paleta }}</p></x-form-panel>@if($s->foto)<x-form-panel titulo="Fotografía recibida" icono="image"><img class="w-40 max-w-full rounded-lg" src="{{ route('solicitudes-cv.foto',$s) }}" alt="Foto adjunta a la solicitud"></x-form-panel>@endif</aside>
<div class="lg:col-span-2"><x-form-panel titulo="Información recibida" icono="clipboard-list">
@php($etiquetas=['pais'=>'País del documento','tipo_documento'=>'Tipo de documento','numero_documento'=>'Documento','primer_nombre'=>'Primer nombre','segundo_nombre'=>'Segundo nombre','primer_apellido'=>'Primer apellido','segundo_apellido'=>'Segundo apellido','nacionalidad'=>'Nacionalidad','pais_residencia'=>'País de residencia','fecha_nacimiento'=>'Fecha de nacimiento','pais_nacimiento'=>'País de nacimiento','municipio_nacimiento'=>'Municipio de nacimiento','departamento_nacimiento'=>'Departamento o provincia','telefono'=>'Celular','telefono_codigo_pais'=>'Código de país','telefono_secundario'=>'Teléfono adicional','correo'=>'Correo electrónico','direccion'=>'Dirección','profesion'=>'Profesión u oficio','perfil_profesional'=>'Perfil profesional','disponibilidad'=>'Disponibilidad','cualidades'=>'Cualidades','autorizacion_laboral'=>'Autorización laboral','estado_civil'=>'Estado civil','numero_hijos'=>'Hijos','inss_nss'=>'Seguro social','nombre_padre'=>'Nombre del padre','nombre_madre'=>'Nombre de la madre','estudios'=>'Estudios y cursos','experiencias'=>'Experiencia laboral','habilidades'=>'Habilidades','idiomas'=>'Idiomas','referencias'=>'Referencias','nivel'=>'Nivel','titulo'=>'Título','institucion'=>'Institución','anio'=>'Año','periodo'=>'Período','detalle'=>'Detalle','cargo'=>'Cargo','empresa'=>'Empresa','descripcion'=>'Descripción','fecha_inicio'=>'Fecha de inicio','fecha_fin'=>'Fecha de finalización','nombre'=>'Nombre','idioma'=>'Idioma','telefono_whatsapp'=>'WhatsApp'])
<dl class="divide-y divide-gray-200 scv-recibida">
@foreach($datos as $campo=>$valor)
@if($valor!==null && $valor!=='' && $valor!==[])
<div class="py-3"><dt class="text-xs font-semibold text-gray-500">{{ $etiquetas[$campo]??ucfirst(str_replace('_',' ',$campo)) }}</dt><dd class="mt-1 text-sm text-gray-800 whitespace-pre-line break-words">
@if(is_array($valor))
    <ul class="space-y-3">
        @foreach($valor as $fila)
            <li class="border border-gray-200 rounded-lg p-3">
                @if(is_array($fila))
                    @foreach($fila as $clave=>$contenido)
                        @if(is_scalar($contenido) && $contenido!=='')
                            <p class="mb-1"><span class="font-semibold">{{ $etiquetas[$clave]??ucfirst(str_replace('_',' ',$clave)) }}:</span> {{ is_bool($contenido)?($contenido?'Sí':'No'):$contenido }}</p>
                        @endif
                    @endforeach
                @else
                    {{ $fila }}
                @endif
            </li>
        @endforeach
    </ul>
@else
    {{ is_bool($valor)?($valor?'Sí':'No'):$valor }}
@endif
</dd></div>
@endif
@endforeach
</dl></x-form-panel></div></div>
@else
<x-form-panel titulo="Enlace cerrado" icono="link-2-off"><p class="text-sm text-gray-600">No se recibió una solicitud antes de que el enlace venciera o se revocara. Puede generar otro enlace desde el listado.</p></x-form-panel>
@endif
</x-layout>
