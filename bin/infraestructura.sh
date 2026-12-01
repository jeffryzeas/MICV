#!/usr/bin/env bash
# Despliegue alternativo aislado con Docker Compose. No migra un VPS nativo.
set -Eeuo pipefail
micv_raiz="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$micv_raiz"
micv_accion="${1:-ayuda}"
case "$micv_accion" in
    preparar)
        if [[ -f infra/.env ]]; then echo 'Se conserva infra/.env y sus claves existentes.'; exit 0; fi
        command -v openssl >/dev/null
        umask 077
        { printf 'APP_URL=http://localhost:8088\nMICV_BIND=127.0.0.1\nMICV_PORT=8088\nSESSION_SECURE_COOKIE=false\n'; printf 'APP_KEY=base64:%s\n' "$(openssl rand -base64 32)"; printf 'DB_PASSWORD=%s\nDB_ROOT_PASSWORD=%s\n' "$(openssl rand -hex 24)" "$(openssl rand -hex 24)"; } > infra/.env
        echo 'infra/.env creado con claves aleatorias. Ajuste APP_URL; consérvelo en sus respaldos privados.';;
    validar|construir|iniciar|estado|logs|actualizar)
        [[ -f infra/.env ]] || { echo 'Primero ejecute: bash bin/infraestructura.sh preparar' >&2; exit 1; }
        micv_compose=(docker compose --env-file infra/.env -f infra/compose.yaml)
        case "$micv_accion" in
            validar) "${micv_compose[@]}" config --quiet;;
            construir) "${micv_compose[@]}" build;;
            iniciar) "${micv_compose[@]}" up -d;;
            estado) "${micv_compose[@]}" ps;;
            logs) "${micv_compose[@]}" logs --tail=80;;
            actualizar)
                # Detiene solo este proyecto para no ejecutar código viejo durante migraciones.
                "${micv_compose[@]}" build
                "${micv_compose[@]}" stop
                "${micv_compose[@]}" up -d --force-recreate;;
        esac;;
    *) printf 'Uso: bash bin/infraestructura.sh preparar|validar|construir|iniciar|estado|logs|actualizar\nConsulte infra/LEAME.md. La instalación nativa sigue disponible en bin/instalar-sistema.sh.\n';;
esac
