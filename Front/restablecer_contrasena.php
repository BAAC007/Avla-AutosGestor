<?php
require_once dirname(__DIR__) . '/Back/inc/session.php';
require_once __DIR__ . '/inc/cabeceras.php';
$cspNonce = aplicar_cabeceras_publicas();
require_once dirname(__DIR__) . '/Back/db.php';
require_once dirname(__DIR__) . '/Back/inc/csrf.php';
require_once dirname(__DIR__) . '/Back/inc/cliente_tokens.php';
require_once dirname(__DIR__) . '/Back/inc/contrasenas.php';
require_once dirname(__DIR__) . '/Back/inc/validaciones.php';

$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nueva = $_POST['contrasena'] ?? '';
    $confirmacion = $_POST['confirmacion'] ?? '';

    if (!csrf_verificar()) {
        $error = 'Token de seguridad inválido. Recarga la página.';
    } elseif (!contrasena_es_segura($nueva)) {
        $error = 'La contraseña debe tener al menos 8 caracteres, combinar 3 tipos de caracteres y no ser común.';
    } elseif ($nueva !== $confirmacion) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        try {
            $conexion->begin_transaction();
            $registro = buscar_token_cliente($conexion, $token, 'recuperacion_contrasena');
            if (!$registro || !marcar_token_cliente_usado($conexion, (int)$registro['id'])) {
                $conexion->rollback();
                $error = 'El enlace no es válido o ha caducado. Solicita uno nuevo.';
            } else {
                $clienteId = (int)$registro['cliente_id'];
                $hash = crear_hash_contrasena($nueva);
                $stmt = $conexion->prepare('UPDATE cliente SET contrasena = ? WHERE id = ? AND activo = 1');
                $stmt->bind_param('si', $hash, $clienteId);
                $stmt->execute();
                if ($stmt->affected_rows !== 1) {
                    throw new RuntimeException('No se pudo actualizar la contraseña del cliente.');
                }
                $stmt->close();

                $stmt = $conexion->prepare(
                    "UPDATE token_cliente SET usado_en = NOW()
                     WHERE cliente_id = ? AND tipo = 'recuperacion_contrasena' AND usado_en IS NULL"
                );
                $stmt->bind_param('i', $clienteId);
                $stmt->execute();
                $stmt->close();
                $conexion->commit();
                $mensaje = 'Contraseña actualizada. Ya puedes iniciar sesión.';
            }
        } catch (Throwable $e) {
            $conexion->rollback();
            error_log('Restablecimiento de contraseña: ' . $e->getMessage());
            $error = 'No se pudo cambiar la contraseña. Inténtalo más tarde.';
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Establecer contraseña - AVLA</title>
    <link rel="stylesheet" href="css/login.css">
</head>
<body>
    <main class="login-container">
        <h1>Establecer contraseña</h1>
        <?php if ($mensaje !== ''): ?>
            <p class="mensaje exito"><?= htmlspecialchars($mensaje) ?></p>
        <?php elseif ($error !== ''): ?>
            <p class="mensaje error"><?= htmlspecialchars($error) ?></p>
        <?php elseif (preg_match('/^[a-f0-9]{64}$/', $token)): ?>
            <form method="post">
                <?= csrf_campo_html() ?>
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <label for="contrasena">Nueva contraseña</label>
                <input id="contrasena" type="password" name="contrasena" minlength="8" maxlength="72" autocomplete="new-password" required>
                <label for="confirmacion">Confirma la contraseña</label>
                <input id="confirmacion" type="password" name="confirmacion" minlength="8" maxlength="72" autocomplete="new-password" required>
                <button type="submit">Guardar contraseña</button>
            </form>
        <?php else: ?>
            <p class="mensaje error">El enlace no es válido o ha caducado.</p>
            <a href="recuperar_contrasena.php">Solicitar otro enlace</a>
        <?php endif; ?>
        <a href="login.php">Iniciar sesión</a>
    </main>
</body>
</html>
