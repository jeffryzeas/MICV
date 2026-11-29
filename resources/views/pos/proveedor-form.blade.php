@php $in='campo';$lb='label-campo';@endphp
<x-layout titulo="Proveedor" activo="pos-proveedores">
@include('pos._barra')
        <form method="POST" action="{{ route('pos.proveedores.guardar') }}" id="fProv" data-jz-confirmar="¿Guardar el proveedor?" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-3 h-max lg:sticky lg:top-20">
            @csrf <input type="hidden" name="id" value="{{ $p->id }}">
            <h2 class="font-semibold text-azul-950" id="tituloProv">{{ $p->exists?'Editar proveedor':'Registrar proveedor' }}</h2>
            <div><label class="{{ $lb }}">Nombre *</label><input name="nombre" value="{{ old('nombre',$p->nombre) }}" required maxlength="150" class="{{ $in }}"></div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="{{ $lb }}">Identificación</label><input name="identificacion" value="{{ old('identificacion',$p->identificacion) }}" maxlength="40" class="{{ $in }}"></div>
                <div><label class="{{ $lb }}">Contacto</label><input name="contacto" value="{{ old('contacto',$p->contacto) }}" maxlength="120" class="{{ $in }}"></div>
                <div><label class="{{ $lb }}">Teléfono</label><input name="telefono" value="{{ old('telefono',$p->telefono) }}" maxlength="40" class="{{ $in }}"></div>
                <div><label class="{{ $lb }}">Correo</label><input name="correo" value="{{ old('correo',$p->correo) }}" type="email" maxlength="150" class="{{ $in }}"></div>
            </div>
            <div><label class="{{ $lb }}">Dirección</label><input name="direccion" value="{{ old('direccion',$p->direccion) }}" maxlength="200" class="{{ $in }}"></div>
            <div><label class="{{ $lb }}">Notas</label><textarea name="notas" rows="2" maxlength="1000" class="{{ $in }}" placeholder="Días de entrega, cuenta para pagos…">{{ old('notas',$p->notas) }}</textarea></div>
            <input type="hidden" name="activo" value="0"><label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="activo" value="1" @checked(old('activo',$p->activo))> Activo</label>
            <div class="flex gap-2"><button class="flex-1 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold py-2.5 rounded-lg">Guardar</button><a href="{{ route('pos.proveedores',['cyber'=>$cyberPos->id]) }}" class="btn btn-sec">Volver al listado</a></div>
        </form>
</x-layout>
