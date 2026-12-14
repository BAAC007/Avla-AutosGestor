<?php
require_once dirname(__DIR__) . '/Back/inc/validaciones.php';

$casos = [
    'DNI válido' => dni_nie_valido('12345678-Z'),
    'NIE válido' => dni_nie_valido('X1234567L'),
    'DNI inválido' => !dni_nie_valido('12345678-A'),
    'teléfono internacional' => telefono_valido('+34 623 258 947'),
    'teléfono corto' => !telefono_valido('1234'),
    'contraseña con variedad' => contrasena_es_segura('ClaveSegura27!'),
    'contraseña común' => !contrasena_es_segura('12345678'),
    'contraseña repetida' => !contrasena_es_segura('aaaaaaA1!'),
];

foreach ($casos as $caso => $correcto) {
    if (!$correcto) {
        throw new RuntimeException('Falló la validación: ' . $caso);
    }
}

echo "Pruebas de validación de registro correctas." . PHP_EOL;
