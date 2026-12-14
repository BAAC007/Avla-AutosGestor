<?php

function api_peticion_permitida(PDO $conexion, string $ip, int $limite = 120): bool
{
    $ipHash = hash('sha256', $ip);
    $stmt = $conexion->prepare(
        'INSERT INTO limite_api (ip_hash, ventana_inicio, peticiones)
         VALUES (?, NOW(), 1)
         ON DUPLICATE KEY UPDATE
           peticiones = IF(
             ventana_inicio < DATE_SUB(NOW(), INTERVAL 1 MINUTE),
             1,
             LEAST(peticiones + 1, 65535)
           ),
           ventana_inicio = IF(
             ventana_inicio < DATE_SUB(NOW(), INTERVAL 1 MINUTE),
             NOW(),
             ventana_inicio
           )'
    );
    $stmt->execute([$ipHash]);

    $stmt = $conexion->prepare('SELECT peticiones FROM limite_api WHERE ip_hash = ?');
    $stmt->execute([$ipHash]);
    $peticiones = (int)$stmt->fetchColumn();

    if (random_int(1, 100) === 1) {
        $conexion->exec('DELETE FROM limite_api WHERE ventana_inicio < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    }

    return $peticiones <= $limite;
}
