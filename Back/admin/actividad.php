<?php
require_once __DIR__ . '/../inc/session.php';
require_once __DIR__ . '/../inc/cabeceras.php';
aplicar_cabeceras_admin();
require_once __DIR__ . '/../inc/auth.php';
requerir_rol('superadmin');
require_once __DIR__ . '/../db.php';

$actividades = $conexion->query(
    'SELECT a.accion, a.entidad, a.entidad_id, a.fecha, a.ip, a.detalles, u.usuario
     FROM registro_actividad a
     LEFT JOIN administrador u ON u.id = a.administrador_id
     ORDER BY a.fecha DESC, a.id DESC
     LIMIT 200'
)->fetch_all(MYSQLI_ASSOC);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Auditoría - AVLA</title>
    <link rel="stylesheet" href="/back-css/escritorio.css">
</head>
<body>
    <nav>
        <h2>Avla Autosgestor</h2>
        <a class="nav-link" href="escritorio.php">Vehículos</a>
        <a class="nav-link" href="administradores.php">Administradores</a>
        <a class="nav-link" href="actividad.php">Auditoría</a>
        <div class="nav-spacer"></div>
        <a class="nav-link nav-link-danger" href="logout.php">Salir</a>
    </nav>
    <main>
        <h1>Registro de actividad</h1>
        <p>Últimas 200 operaciones sensibles.</p>
        <div class="table-wrapper">
            <table>
                <thead><tr><th>Fecha</th><th>Administrador</th><th>Acción</th><th>Entidad</th><th>ID</th><th>IP</th><th>Detalles</th></tr></thead>
                <tbody>
                    <?php foreach ($actividades as $actividad): ?>
                        <tr>
                            <td><?= htmlspecialchars($actividad['fecha']) ?></td>
                            <td><?= htmlspecialchars($actividad['usuario'] ?? 'Cuenta eliminada') ?></td>
                            <td><?= htmlspecialchars($actividad['accion']) ?></td>
                            <td><?= htmlspecialchars($actividad['entidad']) ?></td>
                            <td><?= htmlspecialchars((string)($actividad['entidad_id'] ?? '')) ?></td>
                            <td><?= htmlspecialchars($actividad['ip'] ?? '') ?></td>
                            <td><?= htmlspecialchars($actividad['detalles'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($actividades === []): ?><tr><td colspan="7">No hay actividad registrada.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
