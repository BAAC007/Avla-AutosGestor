<?php
require_once dirname(__DIR__) . '/Back/inc/session.php';
require_once __DIR__ . '/inc/cabeceras.php';
$cspNonce = aplicar_cabeceras_publicas();
require_once dirname(__DIR__) . '/Back/db.php';
require_once dirname(__DIR__) . '/Back/inc/csrf.php';
require_once dirname(__DIR__) . '/Back/inc/contrasenas.php';
require_once dirname(__DIR__) . '/Back/inc/validaciones.php';
require_once dirname(__DIR__) . '/Back/inc/cliente_tokens.php';
require_once dirname(__DIR__) . '/Back/inc/correo.php';
$mensaje = '';
$error = '';
$registroId = 0;

// Validar que $conexion exista
if (!isset($conexion) || !$conexion) {
    die("❌ Error: No hay conexión a la base de datos");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 🔑 Capturar todos los campos del formulario
    $nombre = trim($_POST['nombre'] ?? '');
    $apellidos = trim($_POST['apellidos'] ?? '');
    $usuario = trim($_POST['usuario'] ?? '');
    $dni_nie = trim($_POST['dni_nie'] ?? '');
    $email_real = strtolower(trim($_POST['email_real'] ?? ''));
    $telefono = trim($_POST['telefono'] ?? '');
    $clave = $_POST['clave'] ?? '';
    $clave_confirm = $_POST['clave_confirm'] ?? '';

    // Validaciones
    if (!csrf_verificar()) {
        $error = "Token de seguridad inválido. Recarga la página e inténtalo de nuevo.";
    } elseif (empty($nombre) || empty($apellidos) || empty($usuario) || empty($dni_nie) || empty($email_real) || empty($clave)) {
        $error = "Todos los campos marcados con * son obligatorios";
    } elseif ($clave !== $clave_confirm) {
        $error = "Las contraseñas no coinciden";
    } elseif (strlen($usuario) < 4) {
        $error = "El nombre de usuario debe tener al menos 4 caracteres";
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $usuario)) {
        $error = "El usuario solo puede contener letras, números y guión bajo";
    } elseif (!dni_nie_valido($dni_nie)) {
        $error = "El DNI/NIE no es válido";
    } elseif (!filter_var($email_real, FILTER_VALIDATE_EMAIL)) {
        $error = "Por favor ingresa un email válido";
    } elseif (!telefono_valido($telefono)) {
        $error = "El teléfono no es válido";
    } elseif (!contrasena_es_segura($clave)) {
        $error = "Usa al menos 8 caracteres, combinando 3 tipos de caracteres y evitando contraseñas comunes";
    } else {
        // ✅ Iniciar transacción con MySQLi
        $conexion->begin_transaction();

        try {
            // Paso 1: Verificar si el usuario ya existe
            $stmt = $conexion->prepare("SELECT id FROM cliente WHERE usuario = ?");
            $stmt->bind_param("s", $usuario);
            $stmt->execute();
            $resultado = $stmt->get_result();

            if ($resultado->fetch_assoc()) {
                $error = "No se pudo completar el registro con los datos proporcionados.";
                $conexion->rollback();
                $stmt->close();
            } else {
                $stmt->close();

                // Paso 2: Verificar DNI/NIE duplicado
                $stmt = $conexion->prepare("SELECT id FROM cliente WHERE DNI_NIE = ?");
                $stmt->bind_param("s", $dni_nie);
                $stmt->execute();
                $resultado = $stmt->get_result();

                if ($resultado->fetch_assoc()) {
                    $error = "No se pudo completar el registro con los datos proporcionados.";
                    $conexion->rollback();
                    $stmt->close();
                } else {
                    $stmt->close();

                    // Paso 3: Verificar email duplicado
                    $stmt = $conexion->prepare("SELECT id FROM cliente WHERE email = ?");
                    $stmt->bind_param("s", $email_real);
                    $stmt->execute();
                    $resultado = $stmt->get_result();

                    if ($resultado->fetch_assoc()) {
                        $error = "No se pudo completar el registro con los datos proporcionados.";
                        $conexion->rollback();
                        $stmt->close();
                    } else {
                        $stmt->close();

                        // Paso 4: Hashear contraseña
                        $contrasena_hash = crear_hash_contrasena($clave);

                        // Paso 5: Combinar nombre + apellidos
                        $nombre_completo = trim($nombre . ' ' . $apellidos);

                        // Paso 6: Insertar cliente con TODOS los campos
                        $stmt = $conexion->prepare("
                            INSERT INTO cliente (nombre, usuario, contrasena, DNI_NIE, email, telefono) 
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");

                        // Bind de 6 parámetros: todos strings = "ssssss"
                        $stmt->bind_param("ssssss", $nombre_completo, $usuario, $contrasena_hash, $dni_nie, $email_real, $telefono);

                        if ($stmt->execute()) {
                            $registroId = (int)$conexion->insert_id;
                            $conexion->commit();
                            $mensaje = "Cuenta creada. Revisa tu correo para verificarla antes de iniciar sesión.";

                            // Limpiar campos después del registro exitoso
                            $nombre = $apellidos = $usuario = $dni_nie = $email_real = $telefono = '';
                        } else {
                            $conexion->rollback();
                            $error = "Error al registrar. Intente nuevamente.";
                            error_log("Registro error (INSERT): " . $conexion->error);
                        }
                        $stmt->close();
                    }
                }
            }
        } catch (Exception $e) {
            $conexion->rollback();
            $error = "Error al registrar. Intente nuevamente.";
            error_log("Registro error (Exception): " . $e->getMessage());
        }
    }
}

if ($registroId > 0) {
    try {
        $token = crear_token_cliente($conexion, $registroId, 'verificacion_email', 86400);
        $enlace = url_aplicacion('/verificar_email.php?token=' . rawurlencode($token));
        enviar_correo_cliente(
            $email_real,
            'Verifica tu correo - AVLA Autosgestor',
            'Para activar tu cuenta, confirma que esta dirección de correo es tuya.',
            $enlace
        );
    } catch (Throwable $e) {
        error_log('Envío de verificación de registro: ' . $e->getMessage());
        $mensaje = '';
        $error = 'La cuenta se creó, pero no pudimos enviar el correo. Puedes solicitar otro enlace desde la opción de reenvío.';
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro - Concesionario AVLA</title>
    <link rel="stylesheet" href="css/register.css">
    <link rel="icon" href="imagenes/favicon/favicon.ico" type="image/x-icon">
    <link rel="icon" href="imagenes/Avlalogo.png" type="image/png">
</head>

<body>
    <div class="register-container">
        <h1> Registro</h1>

        <?php if ($error): ?>
            <div class="mensaje error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if ($mensaje): ?>
            <div class="mensaje exito"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>

        <form action="register.php" method="POST">
            <?php echo csrf_campo_html(); ?>
            <div id="input">
                <input type="text" name="nombre" placeholder="Nombre(s) *" required
                    value="<?php echo htmlspecialchars($nombre ?? ''); ?>">
            </div>
            <div id="input">
                <input type="text" name="apellidos" placeholder="Apellidos *" required
                    value="<?php echo htmlspecialchars($apellidos ?? ''); ?>">
            </div>
            <div id="input">
                <input type="text" name="usuario" placeholder="Nombre de usuario *" required
                    value="<?php echo htmlspecialchars($usuario ?? ''); ?>" minlength="4" maxlength="50">
                <small class="form-note"> Solo letras, números y guión bajo. Mínimo 4 caracteres.</small>
            </div>
            <div id="input">
                <input type="text" name="dni_nie" placeholder="DNI/NIE *" required
                    value="<?php echo htmlspecialchars($dni_nie ?? ''); ?>" maxlength="9">
            </div>
            <div id="input">
                <input type="email" name="email_real" placeholder="Email *" required
                    value="<?php echo htmlspecialchars($email_real ?? ''); ?>">
                <small class="form-note"> Recibirás ofertas y facturas en este email</small>
            </div>
            <div id="input">
                <input type="tel" name="telefono" placeholder="Teléfono *" required
                    value="<?php echo htmlspecialchars($telefono ?? ''); ?>" pattern="[+0-9(). -]{8,20}" title="Introduce un teléfono válido" maxlength="20">
                <small class="form-note"> Ejemplo +34 623 258 947</small>
            </div>
            <div id="input">
                <input type="password" name="clave" placeholder="Contraseña *" required minlength="8" maxlength="72">
                    <small class="form-note"> Mínimo 8 caracteres; combina mayúsculas, minúsculas, números o símbolos</small>
            </div>
            <div id="input">
                    <input type="password" name="clave_confirm" placeholder="Confirmar contraseña *" required minlength="8" maxlength="72">
            </div>
            <div class="button">
                <button type="submit">Crear Cuenta</button>
            </div>
        </form>

        <a href="login.php" class="login-link">¿Ya tienes cuenta? Inicia sesión</a>
        <a href="reenviar_verificacion.php" class="login-link">¿No recibiste el correo de verificación?</a>
    </div>

    <script nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
        // Validación mejorada de contraseñas y usuario
        document.querySelector('form').addEventListener('submit', function(e) {
            const clave = document.querySelector('[name="clave"]').value;
            const confirm = document.querySelector('[name="clave_confirm"]').value;
            const usuario = document.querySelector('[name="usuario"]').value;
            const email = document.querySelector('[name="email_real"]').value;

            // Validar contraseñas
            if (clave !== confirm) {
                e.preventDefault();
                alert('❌ Las contraseñas no coinciden');
                return false;
            }

            if (clave.length < 8 || clave.length > 72) {
                e.preventDefault();
                alert('❌ La contraseña debe tener entre 8 y 72 caracteres');
                return false;
            }

            // Validar usuario
            if (usuario.length < 4) {
                e.preventDefault();
                alert('❌ El nombre de usuario debe tener al menos 4 caracteres');
                return false;
            }

            if (!/^[a-zA-Z0-9_]+$/.test(usuario)) {
                e.preventDefault();
                alert('❌ El usuario solo puede contener letras, números y guión bajo (_)');
                return false;
            }

            // Validar email
            if (!email.includes('@')) {
                e.preventDefault();
                alert('❌ Por favor ingresa un email válido');
                return false;
            }
        });

        // Mostrar sugerencias en tiempo real para el usuario
        document.querySelector('[name="usuario"]').addEventListener('input', function(e) {
            const usuario = e.target.value;
            const regex = /^[a-zA-Z0-9_]*$/;

            if (!regex.test(usuario)) {
                e.target.value = usuario.replace(/[^a-zA-Z0-9_]/g, '');
            }
        });
    </script>
</body>

</html>