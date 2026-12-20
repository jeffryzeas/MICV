@php $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual(); @endphp
<table class="enc"><tr>
    <td style="width:65%">
        @if(!empty($p->logo) && file_exists(\App\Support\Reciclaje::rutaArchivo($p->logo)))
            <img src="{{ \App\Support\Reciclaje::imagenData($p->logo) }}" style="height:34px"><br>
        @endif
        <span class="marca">{{ $p->nombre ?? '' }}<small>RECOLECTAMOS · RECICLAMOS · REUTILIZAMOS</small></span>
    </td>
    <td class="pyme" style="width:35%">
        @if(!empty($p->logo_pyme) && file_exists(\App\Support\Reciclaje::rutaArchivo($p->logo_pyme)))
            <img src="{{ \App\Support\Reciclaje::imagenData($p->logo_pyme) }}" style="height:34px"><br>
        @endif
        PYME · ID {{ $p->id_pyme ?? '' }}
    </td>
</tr></table>
