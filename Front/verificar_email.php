<?php
require_once dirname(__DIR__) . '/Back/inc/session.php';
require_once __DIR__ . '/inc/cabeceras.php';
$cspNonce = aplicar_cabeceras_publicas();
require_once dirname(__DIR__) . '/Back/db.php';
require_once dirname(__DIR__) . '/Back/inc/csrf.php';
require_once dirname(__DIR__) . '/Back/inc/cliente_tokens.php';

$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verificar()) {
        $error = 'Token de seguridad inválido. Recarga la página.';
    } else {
        try {
            $conexion->begin_transaction();
            $registro = buscar_token_cliente($conexion, $token, 'verificacion_email');
            if (!$registro || !marcar_token_cliente_usado($conexion, (int)$registro['id'])) {
                $conexion->rollback();
                $error = 'El enlace no es válido o ha caducado. Solicita uno nuevo.';
            } else {
                $clienteId = (int)$registro['cliente_id'];
                $stmt = $conexion->prepare('UPDATE cliente SET email_verificado = 1 WHERE id = ?');
                $stmt->bind_param('i', $clienteId);
                $stmt->execute();
                $stmt->close();
                $conexion->commit();
                $mensaje = 'Correo verificado. Ya puedes iniciar sesión.';
            }
        } catch (Throwable $e) {
            $conexion->rollback();
            error_log('Verificación de email: ' . $e->getMessage());
            $error = 'No se pudo verificar el correo. Inténtalo más tarde.';
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Confirmar correo - AVLA</title>
    <link rel="stylesheet" href="css/login.css">
</head>
<body>
    <main class="login-container">
        <h1>Confirmar correo</h1>
        <?php if ($mensaje !== ''): ?>
            <p class="mensaje exito"><?= htmlspecialchars($mensaje) ?></p>
        <?php elseif ($error !== ''): ?>
            <p class="mensaje error"><?= htmlspecialchars($error) ?></p>
        <?php elseif (preg_match('/^[a-f0-9]{64}$/', $token)): ?>
            <p>Confirma tu correo para activar la cuenta.</p>
            <form method="post">
                <?= csrf_campo_html() ?>
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <button type="submit">Verificar correo</button>
            </form>
        <?php else: ?>
            <p class="mensaje error">El enlace no es válido o ha caducado.</p>
            <a href="reenviar_verificacion.php">Solicitar otro enlace</a>
        <?php endif; ?>
        <a href="login.php">Iniciar sesión</a>
    </main>
</body>
</html>
