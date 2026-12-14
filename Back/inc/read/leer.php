<?php
require_once dirname(__DIR__) . '/session.php';
?>

<div class="table-wrapper">
  <table>
    <thead>
      <tr>
        <th>Marca</th>
        <th>Modelo</th>
        <th>Año</th>
        <th>VIN</th>
        <th>Precio</th>
        <th>Estado</th>
        <th>Acciones</th>
      </tr>
    </thead>
    <tbody>
      <?php
      include dirname(__DIR__, 2) . "/db.php";

      $sql = "SELECT v.id, v.vin, v.anio, v.precio, v.estado, v.disponibilidad,
               m.nombre as marca_nombre, mo.nombre as modelo_nombre
        FROM vehiculo v
        LEFT JOIN marca m ON v.marca_id = m.id
        LEFT JOIN modelo mo ON v.modelo_id = mo.id
        ORDER BY v.id ASC";

      $resultado = $conexion->query($sql);

      if ($resultado) {
        while ($fila = $resultado->fetch_assoc()) {
          echo "<tr>";
          echo "<td>" . htmlspecialchars($fila['marca_nombre']) . "</td>";
          echo "<td>" . htmlspecialchars($fila['modelo_nombre']) . "</td>";
          echo "<td>" . htmlspecialchars($fila['anio']) . "</td>";
          echo "<td>" . htmlspecialchars($fila['vin']) . "</td>";
          echo "<td>" . number_format($fila['precio'], 2, ',', '.') . " €</td>";
          echo "<td>" . htmlspecialchars($fila['estado']) . " · " . htmlspecialchars($fila['disponibilidad']) . "</td>";
          $csrf = csrf_campo_html();
          $accionesEdicion = admin_tiene_rol('gestor')
              ? "<a href='?accion=editar&id=" . $fila['id'] . "' class='editar' title='Editar'>✏</a>"
              : '';
          $accionBorrado = admin_tiene_rol('superadmin')
              ? "<form method='POST' class='form-eliminar' action='/admin/escritorio.php' style='display:inline'
              data-confirm='¿Seguro que quieres eliminar este vehículo?'>
                  {$csrf}
                  <input type='hidden' name='accion' value='eliminar'>
                  <input type='hidden' name='id' value='" . $fila['id'] . "'>
                  <button type='submit' class='eliminar'>✖</button>
              </form>"
              : '';
          echo "<td>
        {$accionesEdicion}{$accionBorrado}
      </td>";
          echo "</tr>";
        }
      } else {
        error_log('leer.php: ' . $conexion->error);
        echo "<tr><td colspan='7'>No se pudo cargar el listado.</td></tr>";
      }

      $conexion->close();
      ?>
    </tbody>
  </table>