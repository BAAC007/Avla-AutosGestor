<?php

function dni_nie_valido(string $documento): bool
{
    $documento = preg_replace('/[\s.-]+/u', '', trim($documento));
    if ($documento === null) {
        return false;
    }
    $documento = strtoupper($documento);
    $letras = 'TRWAGMYFPDXBNJZSQVHLCKE';

    if (preg_match('/^(\d{8})([A-Z])$/', $documento, $partes)) {
        return $partes[2] === $letras[(int)$partes[1] % 23];
    }

    if (preg_match('/^([XYZ])(\d{7})([A-Z])$/', $documento, $partes)) {
        $prefijo = ['X' => '0', 'Y' => '1', 'Z' => '2'][$partes[1]];
        return $partes[3] === $letras[(int)($prefijo . $partes[2]) % 23];
    }

    return false;
}

function telefono_valido(string $telefono): bool
{
    if (!preg_match('/^\+?[0-9][0-9(). -]{6,19}$/', trim($telefono))) {
        return false;
    }

    $digitos = preg_replace('/\D/', '', $telefono);
    return strlen($digitos) >= 8 && strlen($digitos) <= 15;
}

function contrasena_es_segura(string $contrasena, int $minimo = 8): bool
{
    if (preg_match_all('/./us', $contrasena, $caracteres) === false
        || count($caracteres[0]) < $minimo
        || strlen($contrasena) > 72) {
        return false;
    }

    $normalizada = strtolower($contrasena);
    if (in_array($normalizada, ['password', 'password1', 'qwerty123', 'admin123', '12345678'], true)) {
        return false;
    }

    $clases = [
        '/\p{Ll}/u',
        '/\p{Lu}/u',
        '/\p{N}/u',
        '/[^\p{L}\p{N}]/u',
    ];
    $clasesPresentes = 0;
    foreach ($clases as $clase) {
        $clasesPresentes += preg_match($clase, $contrasena) === 1 ? 1 : 0;
    }

    return $clasesPresentes >= 3 && !preg_match('/(.)\1{5,}/us', $contrasena);
}
