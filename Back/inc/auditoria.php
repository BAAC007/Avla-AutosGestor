<?php

function registrar_actividad(
    string $accion,
    string $entidad,
    ?int $entidadId = null,
    ?string $detalles = null
): void {
    require_once dirname(__DIR__) . '/db.php';
    global $conexion;

    $administradorId = (int)($_SESSION['admin_id'] ?? 0);
    if ($administradorId <= 0) {
        throw new RuntimeException('No se puede auditar una acción sin administrador autenticado.');
    }

    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
    $stmt = $conexion->prepare(
        'INSERT INTO registro_actividad
            (administrador_id, accion, entidad, entidad_id, ip, detalles)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('ississ', $administradorId, $accion, $entidad, $entidadId, $ip, $detalles);
    $stmt->execute();
    $stmt->close();
}
