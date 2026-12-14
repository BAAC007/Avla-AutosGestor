<?php

function aplicar_cabeceras_publicas(): string
{
    $nonce = base64_encode(random_bytes(18));
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

    if (strtolower((string)(getenv('APP_ENV') ?: 'development')) === 'production') {
        header('Strict-Transport-Security: max-age=31536000');
    }

    header(
        "Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . $nonce . "'; "
        . "style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; "
        . "font-src 'self' data:; object-src 'none'; base-uri 'self'; "
        . "frame-ancestors 'none'; form-action 'self'"
    );

    return $nonce;
}
