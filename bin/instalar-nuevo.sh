#!/usr/bin/env bash
# Alias explícito: el instalador completo rechaza proyectos ya configurados.
set -Eeuo pipefail
micv_raiz="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
exec bash "$micv_raiz/bin/instalar-sistema.sh" "$@"
