<?php
require_once __DIR__ . '/../inc/session.php';
require_once __DIR__ . '/../inc/cabeceras.php';
aplicar_cabeceras_admin();
require_once __DIR__ . '/../inc/auth.php';
requerir_rol('superadmin');
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../inc/csrf.php';
require_once __DIR__ . '/../inc/contrasenas.php';
require_once __DIR__ . '/../inc/validaciones.php';
require_once __DIR__ . '/../inc/auditoria.php';

$roles = ['superadmin', 'gestor', 'vendedor'];
$mensajes = [
    'creado' => 'Administrador creado. Deberá cambiar la contraseña al iniciar sesión.',
    'estado_actualizado' => 'Estado actualizado.',
    'csrf' => 'Token de seguridad inválido.',
    'datos' => 'Revisa los datos: usuario, email, rol o contraseña no válidos.',
    'duplicado' => 'No se pudo crear el administrador con esos datos.',
    'protegido' => 'No se puede desactivar esta cuenta porque es la última cuenta superadmin activa.',
    'no_permitido' => 'No puedes desactivar tu propia cuenta.',
    'error' => 'No se pudo guardar el cambio.',
];
$mensaje = $mensajes[$_GET['msg'] ?? ''] ?? '';
$error = $mensajes[$_GET['error'] ?? ''] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    if (!csrf_verificar()) {
        header('Location: administradores.php?error=csrf');
        exit;
    }

    if ($accion === 'crear') {
        $usuario = trim($_POST['usuario'] ?? '');
        $nombre = trim($_POST['nombre_completo'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $rol = $_POST['rol'] ?? '';
        $contrasena = $_POST['contrasena'] ?? '';

        if (
            !preg_match('/^[a-zA-Z0-9_]{4,50}$/', $usuario)
            || $nombre === ''
            || strlen($nombre) > 100
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 100
            || !in_array($rol, $roles, true)
            || !contrasena_es_segura($contrasena, 12)
        ) {
            header('Location: administradores.php?error=datos');
            exit;
        }

        try {
            $conexion->begin_transaction();
            $hash = crear_hash_contrasena($contrasena);
            $stmt = $conexion->prepare(
                'INSERT INTO administrador
                    (usuario, contrasena, email, nombre_completo, activo, rol, cambio_contrasena_pendiente)
                 VALUES (?, ?, ?, ?, 1, ?, 1)'
            );
            $stmt->bind_param('sssss', $usuario, $hash, $email, $nombre, $rol);
            $stmt->execute();
            $nuevoId = (int)$conexion->insert_id;
            $stmt->close();
            registrar_actividad('administrador_creado', 'administrador', $nuevoId, 'rol=' . $rol);
            $conexion->commit();
            header('Location: administradores.php?msg=creado');
            exit;
        } catch (mysqli_sql_exception $e) {
            $conexion->rollback();
            if ((int)$e->getCode() === 1062) {
                header('Location: administradores.php?error=duplicado');
                exit;
            }
            error_log('Alta de administrador: ' . $e->getMessage());
            header('Location: administradores.php?error=error');
            exit;
        } catch (Throwable $e) {
            $conexion->rollback();
            error_log('Alta de administrador: ' . $e->getMessage());
            header('Location: administradores.php?error=error');
            exit;
        }
    }

    if ($accion === 'cambiar_estado') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $activo = filter_var($_POST['activo'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || !in_array($activo, [0, 1], true)) {
            header('Location: administradores.php?error=datos');
            exit;
        }
        if ($activo === 0 && $id === (int)$_SESSION['admin_id']) {
            header('Location: administradores.php?error=no_permitido');
            exit;
        }

        try {
            $conexion->begin_transaction();
            $stmt = $conexion->prepare('SELECT rol, activo FROM administrador WHERE id = ? FOR UPDATE');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $objetivo = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$objetivo) {
                throw new RuntimeException('No existe el administrador solicitado.');
            }

            if ($activo === 0 && $objetivo['rol'] === 'superadmin' && (int)$objetivo['activo'] === 1) {
                $superadmins = $conexion->query(
                    "SELECT id FROM administrador WHERE rol = 'superadmin' AND activo = 1 FOR UPDATE"
                )->fetch_all(MYSQLI_ASSOC);
                if (count($superadmins) <= 1) {
                    $conexion->rollback();
                    header('Location: administradores.php?error=protegido');
                    exit;
                }
            }

            $stmt = $conexion->prepare('UPDATE administrador SET activo = ? WHERE id = ?');
            $stmt->bind_param('ii', $activo, $id);
            $stmt->execute();
            $stmt->close();
            registrar_actividad(
                $activo === 1 ? 'administrador_activado' : 'administrador_desactivado',
                'administrador',
                $id
            );
            $conexion->commit();
            header('Location: administradores.php?msg=estado_actualizado');
            exit;
        } catch (Throwable $e) {
            $conexion->rollback();
            error_log('Cambio de estado administrador: ' . $e->getMessage());
            header('Location: administradores.php?error=error');
            exit;
        }
    }

    header('Location: administradores.php?error=datos');
    exit;
}

$administradores = $conexion->query(
    'SELECT id, usuario, nombre_completo, email, rol, activo, cambio_contrasena_pendiente
     FROM administrador ORDER BY id'
)->fetch_all(MYSQLI_ASSOC);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administradores - AVLA</title>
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
        <h1>Administradores</h1>
        <?php if ($mensaje !== ''): ?><p class="alerta exito"><?= htmlspecialchars($mensaje) ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alerta error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
        <div class="table-wrapper">
            <table>
                <thead><tr><th>Usuario</th><th>Nombre</th><th>Email</th><th>Rol</th><th>Estado</th><th>Acción</th></tr></thead>
                <tbody>
                    <?php foreach ($administradores as $administrador): ?>
                        <tr>
                            <td><?= htmlspecialchars($administrador['usuario']) ?></td>
                            <td><?= htmlspecialchars($administrador['nombre_completo'] ?? '') ?></td>
                            <td><?= htmlspecialchars($administrador['email'] ?? '') ?></td>
                            <td><?= htmlspecialchars($administrador['rol']) ?></td>
                            <td><?= (int)$administrador['activo'] === 1 ? 'Activo' : 'Desactivado' ?>
                                <?= (int)$administrador['cambio_contrasena_pendiente'] === 1 ? ' · Cambio pendiente' : '' ?>
                            </td>
                            <td>
                                <?php if ((int)$administrador['id'] !== (int)$_SESSION['admin_id']): ?>
                                    <form method="post">
                                        <?= csrf_campo_html() ?>
                                        <input type="hidden" name="accion" value="cambiar_estado">
                                        <input type="hidden" name="id" value="<?= (int)$administrador['id'] ?>">
                                        <input type="hidden" name="activo" value="<?= (int)$administrador['activo'] === 1 ? 0 : 1 ?>">
                                        <button type="submit"><?= (int)$administrador['activo'] === 1 ? 'Desactivar' : 'Activar' ?></button>
                                    </form>
                                <?php else: ?>Cuenta actual<?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <section>
            <h2>Crear administrador</h2>
            <p>La contraseña inicial no es predeterminada y deberá cambiarse en el primer acceso.</p>
            <form method="post">
                <?= csrf_campo_html() ?>
                <input type="hidden" name="accion" value="crear">
                <label for="usuario">Usuario</label>
                <input id="usuario" name="usuario" minlength="4" maxlength="50" pattern="[A-Za-z0-9_]+" required>
                <label for="nombre_completo">Nombre completo</label>
                <input id="nombre_completo" name="nombre_completo" maxlength="100" required>
                <label for="email">Email</label>
                <input id="email" type="email" name="email" maxlength="100" required>
                <label for="rol">Rol</label>
                <select id="rol" name="rol" required>
                    <?php foreach ($roles as $rol): ?>
                        <option value="<?= htmlspecialchars($rol) ?>"><?= htmlspecialchars(ucfirst($rol)) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="contrasena">Contraseña temporal (mínimo 12 caracteres)</label>
                <input id="contrasena" type="password" name="contrasena" minlength="12" maxlength="72" autocomplete="new-password" required>
                <button type="submit">Crear</button>
            </form>
        </section>
    </main>
</body>
</html>
