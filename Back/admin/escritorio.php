<?php
//error_reporting(E_ALL);
//ini_set('display_errors', 1);

require_once __DIR__ . '/../inc/session.php';
require_once __DIR__ . '/../inc/cabeceras.php';
aplicar_cabeceras_admin();

require_once dirname(__DIR__) . '/inc/csrf.php';
require_once dirname(__DIR__) . '/inc/auth.php';

requerir_admin();

// Todas las operaciones de escritura pasan por aquí (Back/inc no es accesible por web)
if (isset($_POST['accion'])) {
    $acciones_post = [
        'eliminar'   => '/inc/delete/eliminar.php',
        'crear'      => '/inc/create/procesaformulario.php',
        'actualizar' => '/inc/update/procesaformulario.php',
    ];
    if (isset($acciones_post[$_POST['accion']])) {
        if ($_POST['accion'] === 'eliminar') {
            requerir_rol('superadmin');
        } else {
            requerir_rol('gestor');
        }
        include dirname(__DIR__) . $acciones_post[$_POST['accion']];
        exit;
    }
}
if (in_array($_GET['accion'] ?? '', ['nuevo', 'editar'], true)) {
    requerir_rol('gestor');
}
?>
<!doctype html>
<html lang="es">

<head>
    <title>AVLA Autosgestor - Admin</title>
    <meta charset="utf-8">
    <link rel="stylesheet" href="/back-css/escritorio.css">
    <script src="/back-js/escritorio.js" defer></script>
</head>

<body>
    <nav>
        <h2>Avla Autosgestor</h2>
        <a href="escritorio.php" class="nav-link">Vehículos</a>
        <?php if (admin_tiene_rol('gestor')): ?>
            <a href="escritorio.php?accion=nuevo" class="nav-link">Nuevo vehículo</a>
        <?php endif; ?>
        <a href="cambiar_contrasena.php" class="nav-link">Cambiar contraseña</a>
        <?php if (admin_tiene_rol('superadmin')): ?>
            <a href="administradores.php" class="nav-link">Administradores</a>
            <a href="actividad.php" class="nav-link">Auditoría</a>
        <?php endif; ?>
        <div class="nav-spacer"></div>
        <a href="/" class="nav-link nav-link-secondary">Ver sitio (Frontend)</a>
        <a href="logout.php" class="nav-link nav-link-danger">Salir de admin</a>
    </nav>

    <main>
        <?php
        if (isset($_GET['error'])) {
            echo "<div class='alerta error'>";
            $errores = [
                'id_invalido'                  => 'ID de vehículo no válido',
                'eliminacion_fallida'          => 'No se pudo eliminar el vehículo',
                'tiene_pruebas_manejo'         => 'No se puede eliminar: este vehículo tiene pruebas de manejo registradas',
                'tiene_registros_relacionados' => 'No se puede eliminar: el vehículo tiene registros asociados',
                'csrf_invalido'     => 'Token de seguridad inválido. Recarga la página.',
                'faltan_campos'     => 'Faltan campos obligatorios',
                'vin_invalido'      => 'El VIN debe tener exactamente 17 caracteres',
                'creacion_fallida'  => 'No se pudo registrar el vehículo',
                'actualizacion_fallida' => 'No se pudo actualizar el vehículo',
                'metodo_no_permitido'   => 'Método de solicitud no permitido',
                'prueba_duplicada'      => 'Ya existe una prueba de manejo de este vehículo en esa fecha y hora',
                'datos_invalidos'       => 'Hay datos con formato no válido (revisa fechas, año y precio)',
                'vin_duplicado'         => 'Ya existe un vehículo con ese VIN',
                'matricula_duplicada'   => 'Ya existe un vehículo con esa matrícula',
            ];
            echo htmlspecialchars($errores[$_GET['error']] ?? 'Ocurrió un error');
            echo "</div>";
        }

        if (isset($_GET['msg'])) {
            echo "<div class='alerta exito'>";
            $mensajes = [
                'vehiculo_eliminado'   => 'Vehículo eliminado correctamente',
                'vehiculo_creado'      => 'Vehículo registrado exitosamente',
                'vehiculo_actualizado' => 'Vehículo actualizado correctamente',
            ];
            echo htmlspecialchars($mensajes[$_GET['msg']] ?? 'Operación exitosa');
            echo "</div>";
        }

        if (isset($_GET['accion'])) {
            if ($_GET['accion'] == "nuevo") {
                include "../inc/create/formulario.php";
            } elseif ($_GET['accion'] == "editar") {
                include "../inc/update/formularioactualizar.php";
            }
        } else {
            include "../inc/read/leer.php";
        }
        ?>

        <?php if (!isset($_GET['accion'])): ?>
            <a href="?accion=nuevo" id="nuevo">+</a>
        <?php endif; ?>
    </main>
</body>

</html>