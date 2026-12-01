#!/usr/bin/env bash
# Funciones del modo protegido. No ejecutan nada al cargarse.
micv_instalar_paquetes_faltantes() {
    local micv_pkg micv_simulacion
    local -a micv_faltan=()
    for micv_pkg in "$@"; do
        if ! dpkg-query -W -f='${Status}' "$micv_pkg" 2>/dev/null | grep -q 'install ok installed'; then micv_faltan+=("$micv_pkg"); fi
    done
    if (( ${#micv_faltan[@]} == 0 )); then echo 'Paquetes existentes conservados.'; return 0; fi
    apt-get update
    micv_simulacion="$(apt-get --simulate --no-upgrade --no-remove install "${micv_faltan[@]}")" || return 1
    if grep -Eq '^(Inst [^ ]+ \[|Remv )' <<<"$micv_simulacion"; then
        echo 'No se instalaron estos paquetes: resolverlos requeriría actualizar o quitar componentes existentes.' >&2
        return 1
    fi
    DEBIAN_FRONTEND=noninteractive apt-get install -y --no-upgrade --no-remove -o Dpkg::Options::=--force-confold "${micv_faltan[@]}"
}

micv_copiar_unidad_faltante() {
    local micv_origen="$1" micv_destino="$2" micv_unidad
    micv_unidad="$(basename "$micv_destino")"
    if [[ -e "$micv_destino" || -L "$micv_destino" ]] || systemctl cat "$micv_unidad" >/dev/null 2>&1; then
        echo "Se conserva $micv_unidad, incluida su configuración y su estado."
        return 1
    fi
    # noclobber también evita reemplazar un archivo creado simultáneamente.
    (umask 022; set -o noclobber; cat "$micv_origen" > "$micv_destino") || return 1
    return 0
}

micv_instalar_node_faltante() {
    local micv_arch micv_archivo micv_nombre
    [[ ! -e /opt/micv/node22 && ! -L /opt/micv/node22 ]] || { echo 'Se conserva /opt/micv/node22 existente; revise su ejecutable.' >&2; return 1; }
    case "$(uname -m)" in x86_64) micv_arch=x64;; aarch64) micv_arch=arm64;; *) echo 'Arquitectura Node no admitida.' >&2; return 1;; esac
    curl --fail --location --retry 2 --proto '=https' https://nodejs.org/dist/latest-v22.x/SHASUMS256.txt -o "$micv_tmp/SHASUMS256.txt"
    micv_archivo="$(awk -v arch="$micv_arch" '$2 ~ ("^node-v22\\.[0-9]+\\.[0-9]+-linux-" arch "\\.tar\\.xz$") {print $2}' "$micv_tmp/SHASUMS256.txt")"
    [[ "$micv_archivo" =~ ^node-v22\.[0-9]+\.[0-9]+-linux-(x64|arm64)\.tar\.xz$ ]] || return 1
    curl --fail --location --retry 2 --proto '=https' "https://nodejs.org/dist/latest-v22.x/$micv_archivo" -o "$micv_tmp/$micv_archivo"
    (cd "$micv_tmp"; awk -v file="$micv_archivo" '$2==file' SHASUMS256.txt | sha256sum --check --status)
    mkdir "$micv_tmp/node22"
    tar -xJf "$micv_tmp/$micv_archivo" -C "$micv_tmp/node22" --strip-components=1 --no-same-owner
    chmod -R a+rX "$micv_tmp/node22"
    [[ -d /opt/micv ]] || install -d -m 755 /opt/micv
    mv -T --no-clobber "$micv_tmp/node22" /opt/micv/node22
    [[ ! -e "$micv_tmp/node22" ]] || { echo 'Otro proceso creó Node durante la instalación; se conserva ese destino.' >&2; return 1; }
    for micv_nombre in node npm npx; do
        if [[ ! -e "/usr/local/bin/$micv_nombre" && ! -L "/usr/local/bin/$micv_nombre" ]]; then ln -s "/opt/micv/node22/bin/$micv_nombre" "/usr/local/bin/$micv_nombre"; fi
    done
}
