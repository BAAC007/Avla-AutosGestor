<?php
require_once __DIR__ . '/../inc/session.php';
require_once __DIR__ . '/../inc/cabeceras.php';
aplicar_cabeceras_admin();
require_once __DIR__ . '/../inc/auth.php';
requerir_admin(true);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../inc/csrf.php';
require_once __DIR__ . '/../inc/contrasenas.php';
require_once __DIR__ . '/../inc/validaciones.php';
require_once __DIR__ . '/../inc/auditoria.php';

$error = '';
$exito = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actual = $_POST['contrasena_actual'] ?? '';
    $nueva = $_POST['contrasena_nueva'] ?? '';
    $confirmacion = $_POST['contrasena_confirmar'] ?? '';

    if (!csrf_verificar()) {
        $error = 'Token de seguridad inválido. Recarga la página.';
    } elseif (!contrasena_es_segura($nueva, 12)) {
        $error = 'La contraseña debe tener 12 o más caracteres, combinar 3 tipos de caracteres y no ser común.';
    } elseif ($nueva !== $confirmacion) {
        $error = 'La nueva contraseña y su confirmación no coinciden.';
    } else {
        $administradorId = (int)$_SESSION['admin_id'];
        $stmt = $conexion->prepare('SELECT contrasena FROM administrador WHERE id = ? AND activo = 1');
        $stmt->bind_param('i', $administradorId);
        $stmt->execute();
        $cuenta = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$cuenta || !password_verify($actual, $cuenta['contrasena'])) {
            $error = 'La contraseña actual no es correcta.';
        } else {
            try {
                $conexion->begin_transaction();
                $hash = crear_hash_contrasena($nueva);
                $stmt = $conexion->prepare(
                    'UPDATE administrador
                     SET contrasena = ?, cambio_contrasena_pendiente = 0
                     WHERE id = ? AND activo = 1'
                );
                $stmt->bind_param('si', $hash, $administradorId);
                $stmt->execute();
                $stmt->close();
                registrar_actividad('contrasena_cambiada', 'administrador', $administradorId);
                $conexion->commit();

                $_SESSION['cambio_contrasena_pendiente'] = false;
                session_regenerate_id(true);
                header('Location: escritorio.php');
                exit;
            } catch (Throwable $e) {
                $conexion->rollback();
                error_log('Cambio de contraseña admin: ' . $e->getMessage());
                $error = 'No se pudo guardar el cambio. Inténtalo de nuevo.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cambiar contraseña - AVLA Admin</title>
    <link rel="stylesheet" href="/back-css/index.css">
</head>
<body>
    <main class="login-box">
        <h1>Cambiar contraseña</h1>
        <p>Por seguridad, establece una contraseña nueva para continuar.</p>
        <?php if ($error !== ''): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($exito !== ''): ?><div><?= htmlspecialchars($exito) ?></div><?php endif; ?>
        <form method="post">
            <?= csrf_campo_html() ?>
            <label for="contrasena_actual">Contraseña actual</label>
            <input id="contrasena_actual" type="password" name="contrasena_actual" autocomplete="current-password" required>
            <label for="contrasena_nueva">Contraseña nueva</label>
            <input id="contrasena_nueva" type="password" name="contrasena_nueva" minlength="12" maxlength="72" autocomplete="new-password" required>
            <label for="contrasena_confirmar">Confirmar contraseña nueva</label>
            <input id="contrasena_confirmar" type="password" name="contrasena_confirmar" minlength="12" maxlength="72" autocomplete="new-password" required>
            <button type="submit">Guardar contraseña</button>
        </form>
        <a href="logout.php">Cerrar sesión</a>
    </main>
</body>
</html>
