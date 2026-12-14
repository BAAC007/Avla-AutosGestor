<?php

function aplicar_cabeceras_comunes(): void
{
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

    if (strtolower((string)(getenv('APP_ENV') ?: 'development')) === 'production') {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function aplicar_cabeceras_admin(): void
{
    aplicar_cabeceras_comunes();
    header(
        "Content-Security-Policy: default-src 'self'; script-src 'self'; "
        . "style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
        . "object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'"
    );
}

function aplicar_cabeceras_api(): void
{
    aplicar_cabeceras_comunes();
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
}
