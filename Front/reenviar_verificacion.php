<?php
require_once dirname(__DIR__) . '/Back/inc/session.php';
require_once __DIR__ . '/inc/cabeceras.php';
$cspNonce = aplicar_cabeceras_publicas();
require_once dirname(__DIR__) . '/Back/db.php';
require_once dirname(__DIR__) . '/Back/inc/csrf.php';
require_once dirname(__DIR__) . '/Back/inc/cliente_tokens.php';
require_once dirname(__DIR__) . '/Back/inc/correo.php';

$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verificar()) {
        $error = 'Token de seguridad inválido. Recarga la página.';
    } else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $stmt = $conexion->prepare(
                'SELECT id FROM cliente WHERE email = ? AND activo = 1 AND email_verificado = 0 LIMIT 1'
            );
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $cliente = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($cliente) {
                try {
                    $token = crear_token_cliente($conexion, (int)$cliente['id'], 'verificacion_email', 86400);
                    $enlace = url_aplicacion('/verificar_email.php?token=' . rawurlencode($token));
                    enviar_correo_cliente(
                        $email,
                        'Verifica tu correo - AVLA Autosgestor',
                        'Solicitaste un nuevo enlace para verificar tu correo.',
                        $enlace
                    );
                } catch (Throwable $e) {
                    error_log('Reenvío de verificación: ' . $e->getMessage());
                }
            }
        }

        $mensaje = 'Si existe una cuenta pendiente para ese correo, recibirás un enlace de verificación.';
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reenviar verificación - AVLA</title>
    <link rel="stylesheet" href="css/login.css">
</head>
<body>
    <main class="login-container">
        <h1>Verificar correo</h1>
        <?php if ($mensaje !== ''): ?><p class="mensaje exito"><?= htmlspecialchars($mensaje) ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="mensaje error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
        <form method="post">
            <?= csrf_campo_html() ?>
            <label for="email">Correo electrónico</label>
            <input id="email" type="email" name="email" required autocomplete="email">
            <button type="submit">Enviar enlace</button>
        </form>
        <a href="login.php">Volver a iniciar sesión</a>
    </main>
</body>
</html>
