@php
    use App\Services\RegistroVps as R;
    $hora = fn (int $t) => $t ? \Illuminate\Support\Carbon::createFromTimestamp($t)->timezone('America/Costa_Rica')->format('d/m/Y h:i A') : '—';
    $color = ['critico' => 'bg-red-600 text-white', 'error' => 'bg-red-100 text-red-800', 'aviso' => 'bg-amber-100 text-amber-800', 'info' => 'bg-gray-100 text-gray-600'];
    $url = fn (array $x) => route('admin.errores-vps.index', array_filter(array_merge($f, $x)));
@endphp
<x-layout titulo="Errores del VPS" activo="errores-vps">
    <p class="mb-5 max-w-3xl text-sm text-gray-500">Lo que pasa en el servidor donde corre Mi CV: intentos de entrar, página web, base de datos y servicios. Los errores del programa están en <a class="font-semibold text-azul-800 underline" href="{{ route('admin.errores.index') }}">Errores del sistema</a>.</p>

    @if(!$d['instalado'])
        <section class="panel max-w-3xl">
            <h2 class="mb-2 flex items-center gap-2 text-lg font-bold text-azul-950"><x-icono name="server-cog" class="size-5 text-oro-500" /> Falta activarlo en el servidor</h2>
            <p class="text-sm text-gray-600">Se hace una sola vez, por SSH:</p>
            <code class="mt-3 block break-all rounded-xl bg-gray-900 p-4 text-sm text-gray-100">cd {{ base_path() }} && sudo bash bin/instalar-registro-vps.sh</code>
            <ul class="mt-4 list-disc space-y-1 pl-5 text-sm text-gray-600">
                <li>No instala paquetes ni abre puertos.</li>
                <li>Un programa aparte lee los registros cada 2 minutos y deja un resumen. Mi CV solo puede leer ese resumen: no recibe permisos sobre el servidor.</li>
                <li>Las contraseñas, llaves y tokens que aparezcan en los registros se tapan antes de guardarlos.</li>
            </ul>
        </section>
    @else
        @if($d['atrasado'])
            <p class="mb-4 rounded-xl bg-amber-50 p-3 text-sm font-semibold text-amber-800">La última lectura fue el {{ $hora($d['generado']) }}. El recolector parece detenido: revíselo con <code>systemctl status micv-registro-vps.timer</code></p>
        @endif

        <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach([
                ['Errores en 24 horas', number_format($graves), $graves ? 'text-red-700' : 'text-emerald-700', 'circle-alert'],
                ['Intentos fallidos de entrar', number_format($intentos), $intentos > 500 ? 'text-amber-700' : 'text-azul-950', 'shield-alert'],
                ['Servicios caídos', count($d['situacion']['servicios_caidos'] ?? []), !empty($d['situacion']['servicios_caidos']) ? 'text-red-700' : 'text-emerald-700', 'server'],
                ['Último acceso por SSH', $ultimoAcceso ? $hora($ultimoAcceso['ultima']) : 'Sin registro', 'text-azul-950 !text-base', 'log-in'],
            ] as [$t, $v, $c, $ic])
                <section class="panel !p-4"><p class="flex items-center gap-2 text-xs font-semibold text-gray-500"><x-icono :name="$ic" class="size-4" /> {{ $t }}</p><strong class="mt-2 block text-2xl {{ $c }}">{{ $v }}</strong>
                    @if($loop->last && $ultimoAcceso)<p class="mt-1 truncate text-xs text-gray-500" title="{{ $ultimoAcceso['mensaje'] }}">{{ \Illuminate\Support\Str::after($ultimoAcceso['mensaje'], 'SSH: ') }}</p>@endif
                </section>
            @endforeach
        </div>

        @if($consejos)
            <section class="panel mb-5">
                <h2 class="mb-3 flex items-center gap-2 font-bold text-azul-950"><x-icono name="lightbulb" class="size-5 text-oro-500" /> Por mejorar en el servidor</h2>
                <div class="grid gap-3 lg:grid-cols-2">
                    @foreach($consejos as [$t, $txt, $cmd])
                        <div class="rounded-xl border border-gray-200 p-3 text-sm"><b class="text-gray-800">{{ $t }}</b><p class="mt-1 text-gray-600">{{ $txt }}</p>@if($cmd)<code class="mt-2 block break-all rounded-lg bg-gray-100 px-3 py-2 text-xs text-gray-800">{{ $cmd }}</code>@endif</div>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="panel">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <a href="{{ $url(['categoria' => null]) }}" class="rounded-full px-3 py-1.5 text-sm font-semibold {{ $f['categoria'] ? 'bg-gray-100 text-gray-700' : 'bg-azul-800 text-white' }}">Todo</a>
                @foreach(R::CATEGORIAS as $k => [$t, $ic])
                    @if(!empty($porCategoria[$k]))<a href="{{ $url(['categoria' => $k]) }}" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold {{ $f['categoria'] === $k ? 'bg-azul-800 text-white' : 'bg-gray-100 text-gray-700' }}"><x-icono :name="$ic" class="size-4" /> {{ $t }} <span class="opacity-70">{{ $porCategoria[$k] }}</span></a>@endif
                @endforeach
            </div>
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <form method="GET" class="flex flex-wrap gap-2">
                    @if($f['categoria'])<input type="hidden" name="categoria" value="{{ $f['categoria'] }}">@endif
                    <input type="search" name="q" value="{{ $f['q'] }}" maxlength="100" placeholder="Buscar: IP, servicio, texto…" class="campo w-64" aria-label="Buscar">
                    <select name="nivel" class="campo w-auto" aria-label="Nivel" onchange="this.form.submit()">
                        <option value="">Avisos y errores</option>
                        <option value="todos" @selected($f['nivel'] === 'todos')>Todo, también lo informativo</option>
                        @foreach(R::NIVELES as $k => $t)<option value="{{ $k }}" @selected($f['nivel'] === $k)>Solo {{ mb_strtolower($t) }}</option>@endforeach
                    </select>
                    <button class="btn btn-pri" aria-label="Buscar"><x-icono name="search" class="size-4" /></button>
                </form>
                @if($nuevos)
                    <form method="POST" action="{{ route('admin.errores-vps.visto') }}">@csrf<button class="btn btn-sec"><x-icono name="check-check" class="size-4" /> Marcar como vistos ({{ $nuevos }})</button></form>
                @endif
            </div>

            @forelse($lista as $e)
                <details class="group border-b border-gray-100 last:border-0">
                    <summary class="flex cursor-pointer list-none items-start gap-3 py-3">
                        <span class="mt-0.5 shrink-0 rounded-full px-2 py-0.5 text-[11px] font-bold {{ $color[$e['nivel']] }}">{{ R::NIVELES[$e['nivel']] }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block break-words text-sm font-semibold text-gray-800">{{ \Illuminate\Support\Str::limit($e['mensaje'], 170) }}</span>
                            <span class="mt-0.5 block text-xs text-gray-500">{{ $e['servicio'] }} · {{ $hora($e['ultima']) }}@if($e['nuevo']) · <b class="text-red-600">Nuevo</b>@endif</span>
                        </span>
                        @if($e['veces'] > 1)<span class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-bold text-gray-700" title="Veces que se repitió">×{{ number_format($e['veces']) }}</span>@endif
                        <x-icono name="chevron-down" class="mt-0.5 size-4 shrink-0 text-gray-400 transition group-open:rotate-180" />
                    </summary>
                    <div class="space-y-3 pb-4 pl-1 text-sm">
                        @if($e['pista'])<p class="flex gap-2 rounded-lg bg-blue-50 p-3 text-blue-900"><x-icono name="lightbulb" class="mt-0.5 size-4 shrink-0" /> {{ $e['pista'] }}</p>@endif
                        <pre class="overflow-x-auto whitespace-pre-wrap break-words rounded-lg bg-gray-100 p-3 text-xs text-gray-800" data-copiar>{{ $e['servicio'] }} [{{ $e['nivel'] }}] {{ $e['mensaje'] }}
Primera vez: {{ $hora($e['primera']) }} · Última: {{ $hora($e['ultima']) }} · Veces: {{ $e['veces'] }}</pre>
                        <button type="button" class="btn btn-sec !min-h-9 !py-1.5 text-xs" data-copiar-boton><x-icono name="copy" class="size-4" /> Copiar para pedir ayuda</button>
                    </div>
                </details>
            @empty
                <div class="py-12 text-center text-gray-500"><x-icono name="shield-check" class="mx-auto mb-2 size-10 text-emerald-500" /><p>Nada por aquí{{ $f['q'] || $f['categoria'] || $f['nivel'] ? ' con ese filtro' : '. Su servidor está tranquilo' }}.</p></div>
            @endforelse
            @if($total > 200)<p class="mt-3 text-xs text-gray-500">Se muestran los 200 más recientes de {{ number_format($total) }}. Use el buscador para encontrar otros.</p>@endif
            <p class="mt-4 text-xs text-gray-400">Última lectura: {{ $hora($d['generado']) }} · se guardan los últimos 14 días, con los repetidos juntos.</p>
        </section>
        @push('scripts')
            <script>
            document.addEventListener('click', async (e) => {
                const b = e.target.closest('[data-copiar-boton]');
                if (!b) return;
                try { await navigator.clipboard.writeText(b.parentElement.querySelector('[data-copiar]').textContent); b.lastChild.textContent = ' Copiado'; } catch (x) { b.lastChild.textContent = ' Selecciónelo y cópielo'; }
            });
            </script>
        @endpush
    @endif
</x-layout>
