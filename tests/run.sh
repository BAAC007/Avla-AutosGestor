#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

while IFS= read -r -d '' archivo; do
    php -l "$archivo"
done < <(find . -type f -name '*.php' -not -path './.git/*' -not -path './vendor/*' -print0)

php tests/password_hash_test.php
php tests/validaciones_test.php

BASE_URL="${TEST_BASE_URL:-}"
SECURITY_TESTS="${TEST_SECURITY_READY:-0}"
PROJECT_NAME=""
if [[ -z "$BASE_URL" ]]; then
    command -v docker >/dev/null 2>&1 || {
        echo "Se necesita Docker para iniciar las pruebas HTTP locales." >&2
        exit 1
    }
    PROJECT_NAME="avla-tests-$$"
    TEST_HTTP_PORT="${TEST_HTTP_PORT:-$((18000 + $$ % 40000))}"
    export TEST_HTTP_PORT
    cleanup() {
        docker compose -p "$PROJECT_NAME" -f tests/compose.yaml down --volumes --remove-orphans
    }
    trap cleanup EXIT
    docker compose -p "$PROJECT_NAME" -f tests/compose.yaml up --build --wait -d
    BASE_URL="http://127.0.0.1:$TEST_HTTP_PORT"
    docker compose -p "$PROJECT_NAME" -f tests/compose.yaml exec -T web php /var/www/html/Back/tools/migrar.php
    docker compose -p "$PROJECT_NAME" -f tests/compose.yaml exec -T web php /var/www/html/tests/prepare_security_tests.php
    docker compose -p "$PROJECT_NAME" -f tests/compose.yaml exec -T web php /var/www/html/tests/security_db_test.php
    SECURITY_TESTS=1
fi

listo=0
for intento in $(seq 1 30); do
    estado_inicio="$(curl --silent --output /dev/null --write-out '%{http_code}' "$BASE_URL/" || true)"
    if [[ "$estado_inicio" == "200" ]]; then
        listo=1
        break
    fi
    sleep 1
done
if [[ "$listo" -ne 1 ]]; then
    echo "La aplicación no respondió en $BASE_URL." >&2
    exit 1
fi

comprobar_estado() {
    local ruta="$1"
    local esperado="$2"
    local obtenido
    obtenido="$(curl --silent --show-error --output /dev/null --write-out '%{http_code}' "$BASE_URL$ruta")"
    if [[ "$obtenido" != "$esperado" ]]; then
        echo "HTTP $ruta: se esperaba $esperado y se recibió $obtenido." >&2
        exit 1
    fi
}

comprobar_estado "/" 200
comprobar_estado "/vehiculos.php" 200
comprobar_estado "/register.php" 200
comprobar_estado "/admin/escritorio.php" 302
comprobar_estado "/api/inc/auth.php" 403
comprobar_estado "/api/config/cors.php" 403
comprobar_estado "/api/sql/bbd.sql" 403
comprobar_estado "/api/tools/hash_admin_passwords.php" 403
comprobar_estado "/vehiculos.php?marca=1%20OR%201%3D1&buscar=%27%20OR%201%3D1--" 200

if [[ "$SECURITY_TESTS" == "1" ]]; then
    bash tests/security_http_test.sh "$BASE_URL"
fi

echo "Pruebas HTTP correctas en $BASE_URL."
