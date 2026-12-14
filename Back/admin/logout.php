<?php
require_once __DIR__ . '/../inc/session.php';
require_once __DIR__ . '/../inc/cabeceras.php';
aplicar_cabeceras_admin();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
header('Location: index.php');
exit;
