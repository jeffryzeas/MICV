<x-layout titulo="Panel de ventas" activo="pos-panel">
    @include('pos._barra')
    <div class="page-heading">
        <p class="text-sm text-gray-500">
            {{ $cfg->nombre_comercial ?: $cyberPos->nombre }} · se actualiza solo cada minuto
            <span id="panel-hora" class="tabular-nums">· {{ $ahora->format('h:i a') }}</span>
        </p>
        <div class="flex flex-wrap gap-2">
            <x-ui.button :href="route('pos.reportes')" variant="secondary" icon="chart-column">Reportes por período</x-ui.button>
            <x-ui.button :href="route('pos.vender')" icon="scan-barcode">Ir a vender</x-ui.button>
        </div>
    </div>

    <div id="pos-panel" data-url="{{ route('pos.panel', ['parcial' => 1]) }}">
        @include('pos._panel-contenido')
    </div>

    @push('scripts')
    <script>
    (() => {
        const caja = document.getElementById('pos-panel');
        if (!caja) return;
        // Refresco en segundo plano: solo cuando la pestaña está visible.
        setInterval(async () => {
            if (document.hidden) return;
            try {
                const r = await fetch(caja.dataset.url, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
                if (!r.ok) return;
                caja.innerHTML = await r.text();
                window.jzTablasTarjetas?.(caja);
                if (window.lucide) lucide.createIcons();
                const h = new Date();
                document.getElementById('panel-hora').textContent = '· ' + h.toLocaleTimeString('es', { hour: '2-digit', minute: '2-digit' });
            } catch (e) { /* sin conexión: se intenta en el siguiente minuto */ }
        }, 60000);
    })();
    </script>
    @endpush
</x-layout>
