#!/usr/bin/env bash
set -euo pipefail

BASE_URL="${1:?Usage: security_http_test.sh BASE_URL}"
TEMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TEMP_DIR"' EXIT

fallar() {
    echo "Prueba de seguridad fallida: $1" >&2
    exit 1
}

leer_csrf() {
    local token
    token="$(grep -oE "name='csrf_token' value='[a-f0-9]+'" "$1" | head -n 1 | sed -E "s/.*value='([^']+)'.*/\\1/")"
    [[ -n "$token" ]] || fallar "no se encontró el token CSRF en $1"
    printf '%s' "$token"
}

comprobar_status() {
    [[ "$1" == "$2" ]] || fallar "se esperaba HTTP $2 y se recibió $1"
}

iniciar_sesion() {
    local usuario="$1"
    local archivo="$2"
    local csrf status
    curl --silent --show-error -D "$TEMP_DIR/headers" -c "$TEMP_DIR/cookies" \
        -o "$TEMP_DIR/login.html" "$BASE_URL/admin/index.php"
    csrf="$(leer_csrf "$TEMP_DIR/login.html")"

    if [[ "$usuario" == "security-test-manager" ]]; then
        grep -qiE '^Set-Cookie: [^;]+;.*HttpOnly.*SameSite=Lax' "$TEMP_DIR/headers" \
            || fallar "la cookie de sesión no tiene HttpOnly y SameSite=Lax"
        printf '%s\n' "$csrf" > "$TEMP_DIR/login-csrf"
        SESSION_COOKIE="$(sed -n 's/^Set-Cookie: \([^=]*\)=.*/\1/ip' "$TEMP_DIR/headers" | head -n 1)"
        [[ -n "$SESSION_COOKIE" ]] || fallar "no se emitió la cookie de sesión"
        SESSION_BEFORE="$(awk -v name="$SESSION_COOKIE" '$6 == name {print $7}' "$TEMP_DIR/cookies")"
    fi

    status="$(curl --silent --show-error -D "$TEMP_DIR/response-headers" \
        -b "$TEMP_DIR/cookies" -c "$TEMP_DIR/cookies" -o "$TEMP_DIR/response" \
        -w '%{http_code}' -X POST \
        --data-urlencode "csrf_token=$csrf" \
        --data-urlencode "usuario=$usuario" \
        --data-urlencode 'contrasena=Test-Admin-Login-2026!' \
        "$BASE_URL/admin/index.php")"
    comprobar_status "$status" 302
    if [[ "$usuario" == "security-test-manager" ]]; then
        grep -qi '^Location: .*escritorio.php' "$TEMP_DIR/response-headers" \
            || fallar "el login de gestor no redirigió al escritorio"
    else
        grep -qi '^Location: .*cambiar_contrasena.php' "$TEMP_DIR/response-headers" \
            || fallar "la cuenta pendiente no fue forzada a cambiar su contraseña"
    fi

    if [[ "$usuario" == "security-test-manager" ]]; then
        SESSION_AFTER="$(awk -v name="$SESSION_COOKIE" '$6 == name {print $7}' "$TEMP_DIR/cookies")"
        [[ -n "$SESSION_AFTER" && "$SESSION_BEFORE" != "$SESSION_AFTER" ]] \
            || fallar "el identificador de sesión no cambió tras autenticar"
    fi
    printf '%s\n' "$csrf" > "$archivo"
}

iniciar_sesion security-test-manager "$TEMP_DIR/manager-csrf"
status="$(curl --silent --show-error -b "$TEMP_DIR/cookies" -o /dev/null -w '%{http_code}' \
    "$BASE_URL/admin/escritorio.php")"
comprobar_status "$status" 200
status="$(curl --silent --show-error -b "$TEMP_DIR/cookies" -o /dev/null -w '%{http_code}' \
    "$BASE_URL/admin/administradores.php")"
comprobar_status "$status" 403

csrf="$(cat "$TEMP_DIR/manager-csrf")"
status="$(curl --silent --show-error -b "$TEMP_DIR/cookies" -c "$TEMP_DIR/cookies" \
    -o /dev/null -w '%{http_code}' -X POST \
    --data-urlencode "csrf_token=$csrf" \
    --data-urlencode 'accion=eliminar' \
    --data-urlencode 'id=0' \
    "$BASE_URL/admin/escritorio.php")"
comprobar_status "$status" 403

curl --silent --show-error -b "$TEMP_DIR/cookies" -c "$TEMP_DIR/cookies" \
    -o /dev/null "$BASE_URL/admin/logout.php"
status="$(curl --silent --show-error -b "$TEMP_DIR/cookies" -o /dev/null -w '%{http_code}' \
    "$BASE_URL/admin/escritorio.php")"
comprobar_status "$status" 302

iniciar_sesion security-test-pending "$TEMP_DIR/pending-csrf"
status="$(curl --silent --show-error -b "$TEMP_DIR/cookies" -D "$TEMP_DIR/response-headers" \
    -o /dev/null -w '%{http_code}' "$BASE_URL/admin/escritorio.php")"
comprobar_status "$status" 302
grep -qi '^Location: .*cambiar_contrasena.php' "$TEMP_DIR/response-headers" \
    || fallar "una cuenta pendiente pudo evitar el cambio de contraseña"

curl --silent --show-error -b "$TEMP_DIR/cookies" -c "$TEMP_DIR/cookies" \
    -o "$TEMP_DIR/change-password.html" "$BASE_URL/admin/cambiar_contrasena.php"
csrf="$(leer_csrf "$TEMP_DIR/change-password.html")"
status="$(curl --silent --show-error -b "$TEMP_DIR/cookies" -c "$TEMP_DIR/cookies" \
    -D "$TEMP_DIR/response-headers" -o /dev/null -w '%{http_code}' -X POST \
    --data-urlencode "csrf_token=$csrf" \
    --data-urlencode 'contrasena_actual=Test-Admin-Login-2026!' \
    --data-urlencode 'contrasena_nueva=Updated-Admin-Password-2026!' \
    --data-urlencode 'contrasena_confirmar=Updated-Admin-Password-2026!' \
    "$BASE_URL/admin/cambiar_contrasena.php")"
comprobar_status "$status" 302
grep -qi '^Location: .*escritorio.php' "$TEMP_DIR/response-headers" \
    || fallar "el cambio de contraseña no redirigió al escritorio"
status="$(curl --silent --show-error -b "$TEMP_DIR/cookies" -o /dev/null -w '%{http_code}' \
    "$BASE_URL/admin/escritorio.php")"
comprobar_status "$status" 200

echo "Pruebas HTTP de sesión, roles y cambio obligatorio de contraseña correctas."

curl --silent --show-error -D "$TEMP_DIR/public-headers" -o /dev/null "$BASE_URL/"
grep -qi '^X-Frame-Options: DENY' "$TEMP_DIR/public-headers" \
    || fallar "faltan cabeceras de protección en la página pública"
grep -qi '^Content-Security-Policy:' "$TEMP_DIR/public-headers" \
    || fallar "falta la política CSP en la página pública"

curl --silent --show-error -c "$TEMP_DIR/public-cookies" \
    -o "$TEMP_DIR/recovery-form.html" "$BASE_URL/recuperar_contrasena.php"
csrf="$(leer_csrf "$TEMP_DIR/recovery-form.html")"
for email in security-test-client@example.invalid no-such-client@example.invalid; do
    curl --silent --show-error -b "$TEMP_DIR/public-cookies" -c "$TEMP_DIR/public-cookies" \
        -o "$TEMP_DIR/recovery-$email.html" -X POST \
        --data-urlencode "csrf_token=$csrf" \
        --data-urlencode "email=$email" \
        "$BASE_URL/recuperar_contrasena.php"
done
cmp -s "$TEMP_DIR/recovery-security-test-client@example.invalid.html" \
    "$TEMP_DIR/recovery-no-such-client@example.invalid.html" \
    || fallar "la respuesta de recuperación revela si el email existe"

echo "Pruebas HTTP de cabeceras y respuestas de recuperación genéricas correctas."
