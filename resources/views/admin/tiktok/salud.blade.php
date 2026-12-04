<div class="tt-health" data-activo="{{ $salud['activo'] ? '1' : '0' }}" role="status"><x-icono :name="$salud['activo'] ? 'circle-check' : 'triangle-alert'" class="size-5" />
    <div><strong data-tt-salud>{{ $salud['activo'] ? 'Capturador activo' : 'Capturador sin señal' }}</strong>
        <p data-tt-salud-ayuda>
            {{ $salud['activo'] ? 'Hasta ' . $salud['simultaneos'] . ' conexiones simultáneas. Las cuentas restantes esperan un cupo.' : 'La captura necesita el servicio micv-tiktok. Ejecute el instalador del módulo en el VPS y revise su estado.' }}
        </p>
    </div>
</div>
