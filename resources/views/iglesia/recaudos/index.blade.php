<x-iglesia.pagina titulo="Recaudos" activo="igl-recaudos" nota="Para juntar con una meta: un piano, el techo, un viaje.">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.recaudos.create')" icon="plus">Nuevo recaudo</x-ui.button></x-slot>
    <div class="ig-gente">
        @forelse($recaudos as $x)<a href="{{ route('iglesia.recaudos.show', $x) }}" class="ig-caja block {{ $x->cerrado_en ? 'opacity-70' : '' }}"><div class="ig-cuerpo"><x-iglesia.recaudo :x="$x" :dado="$x->dado ?? 0" /><p class="mt-3 text-sm">{{ $x->obligados_count ? $x->obligados_count.($x->obligados_count === 1 ? ' persona con cuota' : ' personas con cuota') : 'Aporte voluntario' }}</p><p class="text-xs text-gray-500">{{ $x->directiva?->nombre ?? \App\Support\Iglesia::nombreDe($x) }}</p></div></a>
        @empty<section class="ig-caja col-span-full"><x-iglesia.vacio icono="piggy-bank" t="Todavía no hay recaudos" nota="Ponga la meta, elija quiénes tienen cuota y anote cada aporte. El sistema dice cuánto falta." :enlace="route('iglesia.recaudos.create')" boton="Crear el primero" /></section>@endforelse
    </div>
    {{ $recaudos->links() }}
</x-iglesia.pagina>
