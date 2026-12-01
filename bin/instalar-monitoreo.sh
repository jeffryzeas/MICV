#!/usr/bin/env bash
# Agente Netdata del repositorio de Ubuntu/Debian. Solo lectura desde Mi CV.
set -Eeuo pipefail
if [[ "${1:-}" == --plan ]]; then
    echo 'Plan: instalar netdata desde APT, respaldar su configuración y activar el agente en 127.0.0.1:19999.'
    echo 'Sin Netdata Cloud, sin puerto público, retención de métricas limitada a 256 MiB. No se han hecho cambios.'
    exit 0
fi
[[ $# -eq 0 ]] || { echo 'Uso: sudo bash bin/instalar-monitoreo.sh [--plan]' >&2; exit 1; }
[[ $EUID -eq 0 ]] || { echo 'Ejecute: sudo bash bin/instalar-monitoreo.sh' >&2; exit 1; }
command -v apt-get >/dev/null
apt-get update
apt-cache show netdata >/dev/null 2>&1 || { echo 'Su repositorio no ofrece Netdata. Consulte la instalación oficial en https://learn.netdata.cloud/docs/netdata-agent/installation' >&2; exit 1; }
DEBIAN_FRONTEND=noninteractive apt-get install -y python3 curl
install -d -m 755 /etc/netdata
if [[ -f /etc/netdata/netdata.conf ]]; then cp -a /etc/netdata/netdata.conf "/etc/netdata/netdata.conf.micv-$(date -u +%Y%m%d%H%M%S).bak"; fi
python3 - <<'PY'
from configparser import ConfigParser
from pathlib import Path
p=Path('/etc/netdata/netdata.conf')
c=ConfigParser(interpolation=None,strict=False);c.read(p)
for section,values in {'web':{'bind to':'127.0.0.1','default port':'19999'},'db':{'mode':'dbengine','dbengine multihost disk space':'256'},'cloud':{'enabled':'no'}}.items():
    if not c.has_section(section):c.add_section(section)
    for key,value in values.items():c.set(section,key,value)
with p.open('w') as f:c.write(f)
Path('/etc/netdata/.opt-out-from-anonymous-statistics').touch(mode=0o644)
PY
# La configuración de Cloud es independiente en versiones recientes.
if [[ -f /etc/netdata/cloud.conf ]]; then cp -a /etc/netdata/cloud.conf "/etc/netdata/cloud.conf.micv-$(date -u +%Y%m%d%H%M%S).bak"; fi
printf '[global]\n    enabled = no\n' > /etc/netdata/cloud.conf
# La configuración privada existe antes de que el paquete pueda iniciar su servicio.
DEBIAN_FRONTEND=noninteractive apt-get install -y -o Dpkg::Options::=--force-confold netdata
systemctl enable --now netdata
systemctl restart netdata
curl --fail --silent --show-error --max-time 10 http://127.0.0.1:19999/api/v1/info >/dev/null
echo 'Netdata está activo. Abra Monitoreo del VPS como administrador en Mi CV. No publique el puerto 19999.'
