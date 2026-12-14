<?php
require_once __DIR__ . '/inc/cabeceras.php';
aplicar_cabeceras_publicas();
http_response_code(200);
echo 'OK - Front';
?>