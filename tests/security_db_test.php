<?php

require_once dirname(__DIR__) . '/Back/db.php';
require_once dirname(__DIR__) . '/Back/inc/cliente_tokens.php';
require_once dirname(__DIR__) . '/Back/inc/api_rate_limit.php';

$stmt = $conexion->prepare('SELECT id FROM cliente WHERE usuario = ? LIMIT 1');
$usuario = 'security-test-client';
$stmt->bind_param('s', $usuario);
$stmt->execute();
$cliente = $stmt->get_result()->fetch_assoc();
$clienteId = (int)($cliente['id'] ?? 0);
$stmt->close();
if ($clienteId <= 0) {
    throw new RuntimeException('No se encontró el cliente de prueba.');
}

$token = crear_token_cliente($conexion, $clienteId, 'recuperacion_contrasena', 3600);
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    throw new RuntimeException('El token de recuperación no tiene el formato esperado.');
}

$stmt = $conexion->prepare(
    'SELECT token_hash FROM token_cliente WHERE cliente_id = ? AND tipo = ? AND usado_en IS NULL'
);
$tipo = 'recuperacion_contrasena';
$stmt->bind_param('is', $clienteId, $tipo);
$stmt->execute();
$tokenGuardado = $stmt->get_result()->fetch_assoc();
$hashGuardado = $tokenGuardado['token_hash'] ?? null;
$stmt->close();
if (!is_string($hashGuardado) || !hash_equals($hashGuardado, hash('sha256', $token))) {
    throw new RuntimeException('El token no se guardó como hash.');
}

$conexion->begin_transaction();
$registro = buscar_token_cliente($conexion, $token, $tipo);
if (!$registro || !marcar_token_cliente_usado($conexion, (int)$registro['id'])) {
    $conexion->rollback();
    throw new RuntimeException('El token válido no se pudo consumir.');
}
$conexion->commit();

$conexion->begin_transaction();
$tokenReutilizado = buscar_token_cliente($conexion, $token, $tipo);
$conexion->rollback();
if ($tokenReutilizado !== null) {
    throw new RuntimeException('Se aceptó reutilizar un token consumido.');
}

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$ipPrueba = '2001:db8::' . bin2hex(random_bytes(6));
for ($peticion = 1; $peticion <= 121; $peticion++) {
    $permitida = api_peticion_permitida($pdo, $ipPrueba);
    if ($permitida !== ($peticion <= 120)) {
        throw new RuntimeException('El límite de solicitudes del API no coincide con 120 por minuto.');
    }
}

echo "Pruebas de tokens de un solo uso y límite del API correctas.\n";
