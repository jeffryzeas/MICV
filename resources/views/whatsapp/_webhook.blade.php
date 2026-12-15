<div class="grid gap-2 text-sm">
    <label class="grid gap-1"><span class="font-semibold text-gray-700">URL de devolución de llamada</span>
        <span class="flex gap-2"><input readonly value="{{ $webhook }}" class="campo flex-1 font-mono text-xs" onclick="this.select()"><button type="button" class="btn btn-sec" onclick="jzCopiar(@js($webhook), 'URL')" aria-label="Copiar URL"><x-icono name="copy" class="size-4"/></button></span></label>
    <label class="grid gap-1"><span class="font-semibold text-gray-700">Token de verificación</span>
        <span class="flex gap-2"><input readonly value="{{ $cuenta->verify_token }}" class="campo flex-1 font-mono text-xs" onclick="this.select()"><button type="button" class="btn btn-sec" onclick="jzCopiar(@js($cuenta->verify_token), 'Token')" aria-label="Copiar token"><x-icono name="copy" class="size-4"/></button></span></label>
    <p class="text-xs text-gray-500">Campos a suscribir: <code>messages</code>, <code>message_template_status_update</code>, <code>account_update</code>@if($cuenta->coexistencia || !$cuenta->conectada()) y, para la coexistencia con el celular, <code>smb_message_echoes</code>, <code>smb_app_state_sync</code>, <code>history</code>@endif.</p>
    @if($cuenta->conectada() && $cuenta->app_id && $cuenta->app_secret)
        <form method="POST" action="{{ route('whatsapp.conexion.webhook') }}">@csrf<button class="btn btn-sec"><x-icono name="webhook" class="size-4"/>Configurarlo en Meta automáticamente</button></form>
    @endif
</div>
