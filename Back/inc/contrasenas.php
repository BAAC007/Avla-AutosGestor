<?php

function crear_hash_contrasena(string $contrasena): string
{
    return password_hash($contrasena, PASSWORD_BCRYPT, ['cost' => 12]);
}

function contrasena_necesita_rehash(string $hash): bool
{
    return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]);
}
