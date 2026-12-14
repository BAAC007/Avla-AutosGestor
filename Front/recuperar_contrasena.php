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
                'SELECT id FROM cliente WHERE email = ? AND activo = 1 AND email_verificado = 1 LIMIT 1'
            );
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $cliente = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($cliente) {
                try {
                    $token = crear_token_cliente($conexion, (int)$cliente['id'], 'recuperacion_contrasena', 3600);
                    $enlace = url_aplicacion('/restablecer_contrasena.php?token=' . rawurlencode($token));
                    enviar_correo_cliente(
                        $email,
                        'Recupera tu contraseña - AVLA Autosgestor',
                        'Solicitaste restablecer la contraseña de tu cuenta. El enlace caduca en una hora.',
                        $enlace
                    );
                } catch (Throwable $e) {
                    error_log('Solicitud de recuperación de contraseña: ' . $e->getMessage());
                }
            }
        }

        $mensaje = 'Si los datos corresponden a una cuenta verificada, recibirás instrucciones en su correo.';
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recuperar contraseña - AVLA</title>
    <link rel="stylesheet" href="css/login.css">
</head>
<body>
    <main class="login-container">
        <h1>Recuperar contraseña</h1>
        <?php if ($mensaje !== ''): ?><p class="mensaje exito"><?= htmlspecialchars($mensaje) ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="mensaje error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
        <form method="post">
            <?= csrf_campo_html() ?>
            <label for="email">Correo electrónico</label>
            <input id="email" type="email" name="email" required autocomplete="email">
            <button type="submit">Enviar instrucciones</button>
        </form>
        <a href="login.php">Volver a iniciar sesión</a>
    </main>
</body>
</html>
