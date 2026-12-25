#!/usr/bin/env bash
# Activa «Errores del VPS» en Mi CV: un recolector lee los registros del servidor y deja un resumen de solo lectura.
# No abre puertos, no instala paquetes y no le da a la página web permisos sobre el servidor.
# Uso: sudo bash bin/instalar-registro-vps.sh        (ver qué haría: --plan · quitarlo: --quitar)
set -Eeuo pipefail
micv_raiz="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
micv_usuario="${MICV_USUARIO:-www-data}"
micv_programa=/usr/local/lib/micv/registro-vps.py
micv_datos=/var/lib/micv-vps
case "${1:-}" in
    --plan)
        echo "Plan: copiar el recolector a $micv_programa (propiedad de root), crear micv-registro-vps.service y su temporizador"
        echo "cada 2 minutos, y dejar el resumen en $micv_datos/registro.json, legible solo por root y $micv_usuario. No se han hecho cambios."
        exit 0;;
    --quitar)
        [[ $EUID -eq 0 ]] || { echo 'Ejecútelo con sudo.' >&2; exit 1; }
        systemctl disable --now micv-registro-vps.timer 2>/dev/null || true
        rm -f -- /etc/systemd/system/micv-registro-vps.service /etc/systemd/system/micv-registro-vps.timer "$micv_programa"
        rm -rf -- "$micv_datos"
        systemctl daemon-reload
        echo 'Se quitó el registro del VPS. Los registros originales del servidor no se tocaron.'
        exit 0;;
    '') ;;
    *) echo 'Opción desconocida.' >&2; exit 1;;
esac
[[ $EUID -eq 0 ]] || { echo 'Ejecútelo con sudo: sudo bash bin/instalar-registro-vps.sh' >&2; exit 1; }
[[ "$micv_usuario" =~ ^[a-z_][a-z0-9_-]*$ ]] || { echo 'Usuario inválido.' >&2; exit 1; }
micv_grupo="$(id -gn "$micv_usuario")"
command -v systemctl >/dev/null || { echo 'Este servidor no usa systemd.' >&2; exit 1; }
command -v python3 >/dev/null || { echo 'Falta python3: apt-get install python3' >&2; exit 1; }

echo '[1/3] Copiando el recolector fuera de la carpeta del sitio…'
install -d -o root -g root -m 755 /usr/local/lib/micv
install -o root -g root -m 755 "$micv_raiz/resources/registro-vps/recolector.py" "$micv_programa"
install -d -o root -g "$micv_grupo" -m 750 "$micv_datos"

echo '[2/3] Creando el servicio (cada 2 minutos)…'
cat > /etc/systemd/system/micv-registro-vps.service <<UNIDAD
# Gestionado por Mi CV
[Unit]
Description=Resumen de errores del VPS para Mi CV
[Service]
Type=oneshot
ExecStart=/usr/bin/python3 -I $micv_programa --destino $micv_datos --grupo $micv_grupo
TimeoutStartSec=90
Nice=10
IOSchedulingClass=idle
MemoryMax=300M
UMask=0077
NoNewPrivileges=true
CapabilityBoundingSet=CAP_DAC_READ_SEARCH CAP_CHOWN
ProtectSystem=strict
ReadWritePaths=$micv_datos
ProtectHome=true
PrivateTmp=true
PrivateNetwork=true
PrivateDevices=true
ProtectKernelTunables=true
ProtectKernelModules=true
ProtectControlGroups=true
RestrictSUIDSGID=true
RestrictRealtime=true
LockPersonality=true
UNIDAD
cat > /etc/systemd/system/micv-registro-vps.timer <<'UNIDAD'
# Gestionado por Mi CV
[Unit]
Description=Temporizador del resumen de errores del VPS
[Timer]
OnBootSec=1min
OnUnitActiveSec=2min
AccuracySec=15s
[Install]
WantedBy=timers.target
UNIDAD
systemd-analyze verify /etc/systemd/system/micv-registro-vps.service /etc/systemd/system/micv-registro-vps.timer
systemctl daemon-reload
systemctl enable --now micv-registro-vps.timer >/dev/null

echo '[3/3] Primera lectura…'
if ! systemctl start micv-registro-vps.service || [[ ! -s "$micv_datos/registro.json" ]]; then
    echo '✗ No se pudo leer el registro. Detalle:' >&2
    journalctl -u micv-registro-vps -n 20 --no-pager >&2 || true
    exit 1
fi
echo '✓ Listo. En Mi CV abra Seguridad → Errores del VPS.'
