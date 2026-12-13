<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function cargar_entorno_local(): void
{
    $envFile = dirname(__DIR__, 2) . '/.env';
    if (!is_readable($envFile)) {
        return;
    }

    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
        $linea = trim($linea);
        if ($linea === '' || $linea[0] === '#' || !str_contains($linea, '=')) {
            continue;
        }

        [$nombre, $valor] = explode('=', $linea, 2);
        $nombre = trim($nombre);
        $valor = trim($valor);
        if (strlen($valor) >= 2 && $valor[0] === $valor[-1] && ($valor[0] === '"' || $valor[0] === "'")) {
            $valor = substr($valor, 1, -1);
        }

        if (getenv($nombre) === false) {
            putenv($nombre . '=' . $valor);
        }
    }
}

function leer_migraciones(): array
{
    $archivos = glob(dirname(__DIR__) . '/sql/migracion_v*.sql') ?: [];
    $migraciones = [];

    foreach ($archivos as $archivo) {
        $sql = file_get_contents($archivo);
        if ($sql === false || preg_match_all(
            "/INSERT\\s+INTO\\s+schema_version\\s*\\(\\s*version\\s*\\)\\s*VALUES\\s*\\(\\s*'([^']+)'\\s*\\)/i",
            $sql,
            $coincidencias
        ) !== 1) {
            throw new RuntimeException('No se pudo determinar una versión única en ' . basename($archivo) . '.');
        }

        $migraciones[] = [
            'archivo' => $archivo,
            'version' => $coincidencias[1][0],
        ];
    }

    usort($migraciones, static fn(array $a, array $b): int => version_compare($a['version'], $b['version']));
    return $migraciones;
}

function leer_version_actual(mysqli $conexion): ?string
{
    $tabla = $conexion->query(
        "SELECT COUNT(*) AS existe FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = 'schema_version'"
    )->fetch_assoc();

    if ((int)$tabla['existe'] === 0) {
        $tablas = [];
        $resultado = $conexion->query(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()"
        );
        while ($fila = $resultado->fetch_assoc()) {
            $tablas[$fila['table_name']] = true;
        }

        foreach (['administrador', 'vehiculo', 'marca', 'modelo', 'cliente', 'venta', 'prueba_manejo'] as $requerida) {
            if (!isset($tablas[$requerida])) {
                throw new RuntimeException(
                    'La base no parece una instalación v1 válida. Carga primero el esquema base o el dump completo.'
                );
            }
        }
        return null;
    }

    $versiones = $conexion->query('SELECT version FROM schema_version')->fetch_all(MYSQLI_ASSOC);
    if ($versiones === []) {
        throw new RuntimeException(
            'schema_version está vacío: puede haber una migración incompleta. Revisa la base y la copia de seguridad antes de continuar.'
        );
    }

    usort($versiones, static fn(array $a, array $b): int => version_compare($a['version'], $b['version']));
    return $versiones[array_key_last($versiones)]['version'];
}

function ejecutar(): int
{
    cargar_entorno_local();
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require dirname(__DIR__) . '/db.php';

    $migraciones = leer_migraciones();
    $versionActual = leer_version_actual($conexion);
    $pendientes = array_values(array_filter(
        $migraciones,
        static fn(array $migracion): bool => $versionActual === null
            || version_compare($migracion['version'], $versionActual, '>')
    ));

    if ($pendientes === []) {
        echo 'La base de datos ya está al día' . ($versionActual === null ? '.' : ' (versión ' . $versionActual . ').') . PHP_EOL;
        return 0;
    }

    echo "Migraciones pendientes:" . PHP_EOL;
    foreach ($pendientes as $migracion) {
        echo '  ' . $migracion['version'] . ' (' . basename($migracion['archivo']) . ')' . PHP_EOL;
    }
    echo PHP_EOL . "ATENCIÓN: haz una copia de seguridad antes de continuar." . PHP_EOL;
    echo "Las migraciones DDL no se pueden revertir automáticamente." . PHP_EOL;
    echo "Escribe APLICAR para continuar: ";
    $confirmacion = trim((string)fgets(STDIN));
    if ($confirmacion !== 'APLICAR') {
        echo "Cancelado; no se aplicaron cambios." . PHP_EOL;
        return 0;
    }

    foreach ($pendientes as $migracion) {
        echo 'Aplicando ' . $migracion['version'] . '...' . PHP_EOL;
        $sql = file_get_contents($migracion['archivo']);
        if ($sql === false) {
            throw new RuntimeException('No se pudo leer ' . basename($migracion['archivo']) . '.');
        }

        $conexion->multi_query($sql);
        do {
            if ($resultado = $conexion->store_result()) {
                $resultado->free();
            }
        } while ($conexion->more_results() && $conexion->next_result());

        echo 'Versión ' . $migracion['version'] . ' aplicada.' . PHP_EOL;
    }

    return 0;
}

try {
    exit(ejecutar());
} catch (Throwable $error) {
    fwrite(STDERR, 'Error: ' . $error->getMessage() . PHP_EOL);
    fwrite(STDERR, "Si falló una migración, no la repitas a ciegas: revisa su estado y restaura la copia si hace falta." . PHP_EOL);
    exit(1);
}
