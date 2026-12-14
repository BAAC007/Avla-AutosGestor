<?php
// Back/inc/auth.php
// Control de acceso del panel de administración.
// Todo script que modifique datos del admin debe llamar a requerir_admin().

require_once __DIR__ . '/session.php';

function es_admin(): bool
{
    static $validadoId = null;
    static $administradorActivo = false;

    $id = (int)($_SESSION['admin_id'] ?? 0);
    if ($id <= 0 || ($_SESSION['es_admin'] ?? false) !== true) {
        return false;
    }
    if ($validadoId === $id) {
        return $administradorActivo;
    }

    require_once dirname(__DIR__) . '/db.php';
    global $conexion;
    $stmt = $conexion->prepare(
        'SELECT rol, cambio_contrasena_pendiente FROM administrador WHERE id = ? AND activo = 1'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $administrador = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $validadoId = $id;
    $administradorActivo = (bool)$administrador;
    if (!$administrador) {
        cerrar_sesion();
        return false;
    }

    $_SESSION['admin_rol'] = $administrador['rol'];
    $_SESSION['cambio_contrasena_pendiente'] = (bool)$administrador['cambio_contrasena_pendiente'];
    return true;
}

/**
 * Corta la ejecución si no hay un administrador con sesión iniciada.
 */
function requerir_admin(bool $permitirCambioContrasenaPendiente = false): void
{
    if (!es_admin()) {
        header('Location: /admin/index.php?error=acceso_denegado');
        exit;
    }
    if (!$permitirCambioContrasenaPendiente && !empty($_SESSION['cambio_contrasena_pendiente'])) {
        header('Location: /admin/cambiar_contrasena.php');
        exit;
    }
}

/**
 * true si el admin logueado tiene alguno de los roles indicados
 * (superadmin siempre tiene acceso).
 */
function admin_tiene_rol(string ...$roles): bool
{
    if (!es_admin()) {
        return false;
    }
    $rol = $_SESSION['admin_rol'];
    return $rol === 'superadmin' || in_array($rol, $roles, true);
}

function requerir_rol(string ...$roles): void
{
    requerir_admin();
    if (admin_tiene_rol(...$roles)) {
        return;
    }

    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('No tienes permisos para realizar esta acción.');
}

/**
 * Cierra la sesión por completo (datos + cookie).
 */
function cerrar_sesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
