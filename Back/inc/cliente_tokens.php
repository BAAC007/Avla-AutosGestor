<?php

const TIPOS_TOKEN_CLIENTE = ['verificacion_email', 'recuperacion_contrasena'];

function crear_token_cliente(mysqli $conexion, int $clienteId, string $tipo, int $duracionSegundos): string
{
    if (!in_array($tipo, TIPOS_TOKEN_CLIENTE, true) || $clienteId <= 0 || $duracionSegundos <= 0) {
        throw new InvalidArgumentException('Datos de token de cliente no válidos.');
    }

    $conexion->begin_transaction();
    try {
        $stmt = $conexion->prepare('DELETE FROM token_cliente WHERE cliente_id = ? AND tipo = ? AND usado_en IS NULL');
        $stmt->bind_param('is', $clienteId, $tipo);
        $stmt->execute();
        $stmt->close();

        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $expira = date('Y-m-d H:i:s', time() + $duracionSegundos);
        $stmt = $conexion->prepare(
            'INSERT INTO token_cliente (cliente_id, tipo, token_hash, expira_en) VALUES (?, ?, ?, ?)'
        );
        $stmt->bind_param('isss', $clienteId, $tipo, $hash, $expira);
        $stmt->execute();
        $stmt->close();
        $conexion->commit();
        return $token;
    } catch (Throwable $e) {
        $conexion->rollback();
        throw $e;
    }
}

function buscar_token_cliente(mysqli $conexion, string $token, string $tipo): ?array
{
    if (
        !in_array($tipo, TIPOS_TOKEN_CLIENTE, true)
        || !preg_match('/^[a-f0-9]{64}$/', $token)
    ) {
        return null;
    }

    $hash = hash('sha256', $token);
    $stmt = $conexion->prepare(
        'SELECT id, cliente_id FROM token_cliente
         WHERE token_hash = ? AND tipo = ? AND usado_en IS NULL AND expira_en > NOW()
         LIMIT 1 FOR UPDATE'
    );
    $stmt->bind_param('ss', $hash, $tipo);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $fila ?: null;
}

function marcar_token_cliente_usado(mysqli $conexion, int $id): bool
{
    $stmt = $conexion->prepare(
        'UPDATE token_cliente SET usado_en = NOW()
         WHERE id = ? AND usado_en IS NULL AND expira_en > NOW()'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $usado = $stmt->affected_rows === 1;
    $stmt->close();
    return $usado;
}
