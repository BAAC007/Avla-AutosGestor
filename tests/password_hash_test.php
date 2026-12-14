<?php
require_once dirname(__DIR__) . '/Back/inc/contrasenas.php';

$contrasena = 'prueba-segura-123';
$hash = crear_hash_contrasena($contrasena);
$informacion = password_get_info($hash);

if ($informacion['algoName'] !== 'bcrypt' || $informacion['options']['cost'] !== 12) {
    throw new RuntimeException('Las contraseñas nuevas deben usar bcrypt con coste 12.');
}
if (!password_verify($contrasena, $hash)) {
    throw new RuntimeException('El hash generado no valida la contraseña original.');
}
if (contrasena_necesita_rehash($hash)) {
    throw new RuntimeException('Un hash con la configuración requerida no debería necesitar rehash.');
}

$hashDebil = password_hash($contrasena, PASSWORD_BCRYPT, ['cost' => 10]);
if (!contrasena_necesita_rehash($hashDebil)) {
    throw new RuntimeException('Un hash bcrypt de menor coste debe requerir rehash.');
}

echo "Pruebas de hash de contraseñas correctas." . PHP_EOL;
