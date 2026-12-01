#!/usr/bin/env bash
# Completa infraestructura ausente. Por defecto no escribe en la base de datos.
set -Eeuo pipefail
micv_raiz="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
micv_php="${MICV_PHP_BIN:-$(command -v php || true)}"
micv_usuario="${MICV_WEB_USUARIO:-www-data}"
micv_plan=0; micv_comprobar=0; micv_migrar=0; micv_monitoreo=0; micv_sin_paquetes=0; micv_tmp=''
while [[ $# -gt 0 ]]; do
    case "$1" in
        --plan) micv_plan=1; shift;;
        --comprobar) micv_comprobar=1; shift;;
        --migrar) micv_migrar=1; shift;;
        --monitoreo) micv_monitoreo=1; shift;;
        --sin-paquetes) micv_sin_paquetes=1; shift;;
        *) echo "Opción no admitida en modo protegido: $1" >&2; exit 1;;
    esac
done
if (( micv_plan )); then
    echo 'Modo protegido: conservar .env, APP_KEY, conexión SQL, Nginx/HTTPS, sesiones y servicios existentes.'
    echo 'Solo paquetes ausentes, dependencias ausentes y unidades systemd que todavía no existan. No se reinician unidades existentes.'
    if (( micv_migrar )); then echo 'Migraciones pendientes: solo después de obtener y verificar un respaldo de base de datos, .env y configuración en uso.';
    else echo 'No se ejecutan migraciones ni se escribe en la base de datos. Use --migrar si necesita aplicar las pendientes con respaldo.'; fi
    if (( micv_monitoreo )); then echo 'Netdata: instalar solo si no existe; conservar toda configuración existente.'; fi
    echo 'Plan: no se hizo ningún cambio.'
    exit 0
fi
cd "$micv_raiz"
[[ -f .env && -f vendor/autoload.php ]] || { echo 'Este comando requiere una instalación existente con su .env y vendor. No crea otra base ni otro .env.' >&2; exit 1; }
[[ -n "$micv_php" && -x "$micv_php" ]] || { echo 'No se encontró PHP.' >&2; exit 1; }
# Primero comprobar la conexión original, sin paquetes ni creación de bases.
micv_estado="$("$micv_php" resources/instalacion/existente.php --verificar)"
if (( micv_comprobar )); then printf '%s\n' "$micv_estado"; exit 0; fi
[[ $EUID -eq 0 && "$micv_usuario" != root ]] || { echo 'Ejecute: sudo bash bin/completar-sistema.sh' >&2; exit 1; }
id "$micv_usuario" >/dev/null
[[ "$micv_raiz" =~ ^/[A-Za-z0-9_./+-]+$ ]] || { echo 'La ruta debe ser absoluta y sin espacios.' >&2; exit 1; }
exec 9>"/run/lock/micv-$(printf '%s' "$micv_raiz" | sha256sum | cut -c1-12).lock"
flock -n 9 || { echo 'Hay otro instalador en ejecución.' >&2; exit 1; }
micv_env_hash="$(sha256sum .env | cut -d' ' -f1)"
micv_tmp="$(mktemp -d)"
trap '[[ -z "$micv_tmp" ]] || rm -rf -- "$micv_tmp"' EXIT
trap 'echo "Se detuvo el modo protegido en la línea $LINENO. No se reinicia ni restaura la base automáticamente." >&2' ERR
source resources/instalacion/conservador.sh
if (( ! micv_sin_paquetes )); then
    command -v apt-get >/dev/null
    micv_version="$("$micv_php" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
    micv_paquetes=(python3 python3-venv ffmpeg espeak-ng fonts-dejavu-core fonts-liberation curl ca-certificates unzip xz-utils)
    if ! command -v composer >/dev/null; then micv_paquetes+=(composer); fi
    if (( micv_migrar )) && ! command -v mariadb-dump >/dev/null && ! command -v mysqldump >/dev/null; then
        micv_driver="$(printf '%s' "$micv_estado" | "$micv_php" -r '$d=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);echo $d["driver"];')"
        if [[ "$micv_driver" == mysql ]]; then micv_paquetes+=(mariadb-client); fi
    fi
    for micv_ext in curl mbstring xml zip gd intl bcmath; do
        micv_modulo="$micv_ext"; [[ "$micv_ext" != xml ]] || micv_modulo=dom
        if ! "$micv_php" -r 'exit(extension_loaded($argv[1])?0:1);' "$micv_modulo"; then micv_paquetes+=("php$micv_version-$micv_ext"); fi
    done
    micv_instalar_paquetes_faltantes "${micv_paquetes[@]}"
fi
command -v python3 >/dev/null
"$micv_php" resources/instalacion/existente.php --rutas > "$micv_tmp/rutas"
mapfile -t micv_rutas < "$micv_tmp/rutas"
micv_node="${micv_rutas[0]:-$(command -v node || true)}"
micv_npm="${micv_rutas[1]:-$(command -v npm || true)}"
if [[ -z "$micv_node" && -z "${micv_rutas[0]}" ]]; then
    micv_instalar_node_faltante
    micv_node=/opt/micv/node22/bin/node
    [[ -n "${micv_rutas[1]}" ]] || micv_npm=/opt/micv/node22/bin/npm
fi
[[ -n "$micv_node" && -x "$micv_node" && -n "$micv_npm" && -x "$micv_npm" ]] || { echo 'Falta Node/npm o una ruta configurada no funciona. Se conserva su configuración; prepare Node 22 y vuelva a ejecutar.' >&2; exit 1; }
"$micv_node" -e 'if(Number(process.versions.node.split(".")[0])<22){console.error("Se necesita Node 22. No se reemplaza la versión existente automáticamente.");process.exit(1)}'
# No se usa npm ci: borraría node_modules. Los árboles existentes se conservan.
if [[ ! -d node_modules ]]; then
    env PATH="$(dirname "$micv_node"):$PATH" PUPPETEER_SKIP_DOWNLOAD=true "$micv_npm" ci --omit=dev --ignore-scripts
else
    "$micv_node" -e 'for(const name of Object.keys(require("./package.json").dependencies||{})){try{require.resolve(name)}catch{console.error("Falta dependencia Node:",name,". Se conserva node_modules; revise la instalación de dependencias.");process.exitCode=1}}'
fi
# Composer solo agrega paquetes si su plan no cambia ni elimina los instalados.
if command -v composer >/dev/null; then
    micv_composer_op=(--no-scripts --no-interaction)
    micv_con_dev="$("$micv_php" -r '$i=require "vendor/composer/installed.php";echo !empty($i["root"]["dev"])?"si":"no";')"
    if [[ "$micv_con_dev" == no ]]; then micv_composer_op+=(--no-dev); fi
    COMPOSER_ALLOW_SUPERUSER=1 composer install --dry-run "${micv_composer_op[@]}" >"$micv_tmp/composer-plan" 2>&1
    if grep -Eq '(Upgrading|Downgrading|Removing) |[1-9][0-9]* (updates?|removals?)' "$micv_tmp/composer-plan"; then
        echo 'Se conserva vendor: el lockfile requiere cambios de versiones. Revise las dependencias antes de actualizar; no se reemplazó ninguna.' >&2; exit 1
    fi
    if grep -Eq '([1-9][0-9]* installs?|Installing )' "$micv_tmp/composer-plan"; then COMPOSER_ALLOW_SUPERUSER=1 composer install "${micv_composer_op[@]}"; fi
fi
for micv_modulo in tiktok telegram-cv; do
    if [[ "$micv_modulo" == tiktok ]]; then micv_python="${micv_rutas[3]}"; micv_import=TikTokLive; else micv_python="${micv_rutas[4]}"; micv_import=telethon; fi
    micv_venv="$(dirname "$(dirname "$micv_python")")"
    if [[ ! -e "$micv_venv" && ! -L "$micv_venv" ]]; then python3 -m venv "$micv_venv"; chown -R "$micv_usuario:$micv_usuario" "$micv_venv"; fi
    if ! "$micv_python" -c "import $micv_import" >/dev/null 2>&1; then
        "$micv_python" -m pip install --dry-run --report "$micv_tmp/pip.json" -r "resources/$micv_modulo/requirements.txt" >/dev/null
        "$micv_python" - "$micv_tmp/pip.json" <<'PY'
import importlib.metadata,json,sys
for item in json.load(open(sys.argv[1])).get('install',[]):
    name=item['metadata']['name']
    try:importlib.metadata.version(name)
    except importlib.metadata.PackageNotFoundError:continue
    raise SystemExit('Se conserva la versión instalada de '+name+'. La reparación requiere revisar sus dependencias.')
PY
        runuser -u "$micv_usuario" -- "$micv_python" -m pip install --no-cache-dir -r "resources/$micv_modulo/requirements.txt"
    else echo "Se conserva el entorno Python de $micv_modulo."; fi
done
micv_chrome="${micv_rutas[2]:-}"
micv_chrome_puppeteer="$("$micv_node" -e 'process.stdout.write(require("puppeteer").executablePath())')"
if [[ -n "$micv_chrome" && ! -x "$micv_chrome" && "$micv_chrome" != "$micv_chrome_puppeteer" ]]; then
    echo 'La ruta Chromium configurada no existe. Se conserva .env; repare esa ruta antes de continuar.' >&2; exit 1
fi
if [[ ! -x "${micv_chrome:-$micv_chrome_puppeteer}" ]]; then
    if [[ ! -d .cache ]]; then install -d -m 770 -o "$micv_usuario" -g "$micv_usuario" .cache; fi
    if [[ ! -d .cache/puppeteer ]]; then install -d -m 770 -o "$micv_usuario" -g "$micv_usuario" .cache/puppeteer; fi
    runuser -u "$micv_usuario" -- env PUPPETEER_CACHE_DIR="$micv_raiz/.cache/puppeteer" "$micv_node" node_modules/puppeteer/lib/cjs/puppeteer/node/cli.js browsers install chrome
fi
if (( micv_migrar )); then "$micv_php" resources/instalacion/existente.php --migrar "$micv_usuario"; fi
micv_estado="$("$micv_php" resources/instalacion/existente.php --verificar)"
micv_pendientes="$(printf '%s' "$micv_estado" | "$micv_php" -r '$d=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);echo count($d["pendientes"]);')"
python3 resources/instalacion/servicios.py --raiz "$micv_raiz" --php "$micv_php" --usuario "$micv_usuario" --destino "$micv_tmp/unidades" >/dev/null
micv_nuevas=()
if (( micv_pendientes > 0 )); then
    echo "Hay $micv_pendientes migraciones pendientes. No se instalan ni inician trabajadores nuevos hasta aplicar las pendientes con --migrar y respaldo."
else
for micv_archivo in "$micv_tmp"/unidades/*; do
    micv_unidad="$(basename "$micv_archivo")"
    if micv_copiar_unidad_faltante "$micv_archivo" "/etc/systemd/system/$micv_unidad"; then micv_nuevas+=("$micv_unidad"); fi
done
fi
if (( ${#micv_nuevas[@]} )); then
    systemctl daemon-reload
    if (( micv_pendientes == 0 )); then
        for micv_unidad in "${micv_nuevas[@]}"; do
            [[ "$micv_unidad" != micv-scheduler.service && "$micv_unidad" != micv-tiktok-limpieza.service ]] || continue
            if [[ "$micv_unidad" == micv-scheduler.timer ]]; then
                micv_cron=0
                for micv_cron_usuario in root "$micv_usuario" "${SUDO_USER:-root}"; do
                    if crontab -u "$micv_cron_usuario" -l 2>/dev/null | grep -F "$micv_raiz" | grep -q 'schedule:run'; then micv_cron=1; fi
                done
                if (( micv_cron )); then echo 'Se conserva el cron existente; no se activa otro planificador.'; continue; fi
            fi
            systemctl enable --now "$micv_unidad"
        done
        echo 'Se activaron solo unidades nuevas; se conservan los servicios y la programación existentes.'
    else echo "Hay $micv_pendientes migraciones pendientes. Las unidades nuevas quedan sin iniciar. Use --migrar para aplicar las pendientes con respaldo."; fi
fi
if (( micv_monitoreo )); then
    if [[ -e /etc/netdata/netdata.conf || -e /etc/netdata/cloud.conf || -d /etc/netdata ]] || systemctl cat netdata.service >/dev/null 2>&1; then echo 'Se conserva Netdata existente y su configuración.';
    else bash bin/instalar-monitoreo.sh --solo-faltantes; fi
fi
[[ "$micv_env_hash" == "$(sha256sum .env | cut -d' ' -f1)" ]] || { echo 'Se detectó un cambio externo en .env durante el proceso. Revíselo; no se restaura ni reemplaza automáticamente.' >&2; exit 1; }
echo 'Modo protegido terminado: .env, clave, conexión SQL, Nginx/HTTPS y servicios existentes conservados.'
if (( ! micv_migrar )); then echo 'El instalador no ejecutó migraciones ni SQL de escritura. Los trabajadores conservan sus operaciones normales.'; fi
