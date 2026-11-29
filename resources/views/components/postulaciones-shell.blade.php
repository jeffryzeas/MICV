@props(['titulo','tab'=>'envios'])
<x-layout :titulo="$titulo" :activo="'postulaciones-'.($tab==='nuevo'?'nuevo':$tab)">
    <div class="gestion postulaciones">
        @php($acciones=collect(['envios'=>['postulaciones.index','Historial de envíos'],'nuevo'=>['postulaciones.crear','Enviar currículum'],'empresas'=>['postulaciones.empresas','Empresas destinatarias'],'gmail'=>['postulaciones.gmail','Configurar Gmail']])->map(fn($i,$k)=>['url'=>route($i[0]),'label'=>$i[1],'active'=>$tab===$k,'primary'=>$k==='nuevo','icon'=>'send'])->values()->all())
        <x-module-menu :items="$acciones" label="Acciones de correo"/>
        {{ $slot }}
    </div>
</x-layout>
