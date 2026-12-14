<?php

require_once dirname(__DIR__) . '/Back/db.php';

$cuentas = [
    ['security-test-manager', 'Security Test Manager', 0],
    ['security-test-pending', 'Security Test Pending', 1],
];
$contrasena = 'Test-Admin-Login-2026!';

foreach ($cuentas as [$usuario, $nombre, $cambioPendiente]) {
    $hash = password_hash($contrasena, PASSWORD_DEFAULT);
    $email = $usuario . '@example.invalid';
    $rol = 'gestor';
    $activo = 1;
    $stmt = $conexion->prepare(
        'INSERT INTO administrador
            (usuario, contrasena, email, nombre_completo, activo, rol, cambio_contrasena_pendiente)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            contrasena = VALUES(contrasena),
            email = VALUES(email),
            nombre_completo = VALUES(nombre_completo),
            activo = VALUES(activo),
            rol = VALUES(rol),
            cambio_contrasena_pendiente = VALUES(cambio_contrasena_pendiente)'
    );
    $stmt->bind_param('ssssisi', $usuario, $hash, $email, $nombre, $activo, $rol, $cambioPendiente);
    $stmt->execute();
    $stmt->close();
}

$clienteNombre = 'Security Test Client';
$clienteHash = password_hash($contrasena, PASSWORD_DEFAULT);
$clienteUsuario = 'security-test-client';
$clienteDni = '00000000T';
$clienteEmail = 'security-test-client@example.invalid';
$clienteTelefono = '600123456';
$clienteActivo = 1;
$clienteVerificado = 1;
$stmt = $conexion->prepare(
    'INSERT INTO cliente
        (nombre, contrasena, usuario, DNI_NIE, email, telefono, activo, email_verificado)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE
        contrasena = VALUES(contrasena),
        telefono = VALUES(telefono),
        activo = VALUES(activo),
        email_verificado = VALUES(email_verificado)'
);
$stmt->bind_param(
    'ssssssii',
    $clienteNombre,
    $clienteHash,
    $clienteUsuario,
    $clienteDni,
    $clienteEmail,
    $clienteTelefono,
    $clienteActivo,
    $clienteVerificado
);
$stmt->execute();
$stmt->close();

$conexion->close();
