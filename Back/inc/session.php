<?php

require_once dirname(__DIR__) . '/db.php';

final class MysqlSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private mysqli $db;
    private ?string $lockedId = null;

    public function __construct()
    {
        $this->db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)DB_PORT);
        if ($this->db->connect_error) {
            throw new RuntimeException('No se pudo conectar al almacenamiento de sesiones.');
        }
        $this->db->set_charset(DB_CHARSET);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        $this->releaseLock();
        return true;
    }

    public function read(string $id): string|false
    {
        if ($this->lockedId !== $id) {
            $this->releaseLock();
            $lock = $this->lockName($id);
            $stmt = $this->db->prepare('SELECT GET_LOCK(?, 5)');
            $stmt->bind_param('s', $lock);
            $stmt->execute();
            $stmt->bind_result($acquired);
            $stmt->fetch();
            $stmt->close();
            if ((int)$acquired !== 1) {
                throw new RuntimeException('No se pudo bloquear la sesión para lectura.');
            }
            $this->lockedId = $id;
        }

        $limite = time() - 1800;
        $stmt = $this->db->prepare('SELECT datos FROM sesion WHERE id = ? AND actualizado >= ?');
        $stmt->bind_param('si', $id, $limite);
        $stmt->execute();
        $stmt->bind_result($datos);
        $encontrado = $stmt->fetch();
        $stmt->close();

        return $encontrado ? (string)$datos : '';
    }

    public function write(string $id, string $data): bool
    {
        $actualizado = time();
        $stmt = $this->db->prepare(
            'INSERT INTO sesion (id, datos, actualizado) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE datos = VALUES(datos), actualizado = VALUES(actualizado)'
        );
        $stmt->bind_param('ssi', $id, $data, $actualizado);
        $resultado = $stmt->execute();
        $stmt->close();
        return $resultado;
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM sesion WHERE id = ?');
        $stmt->bind_param('s', $id);
        $resultado = $stmt->execute();
        $stmt->close();
        return $resultado;
    }

    public function gc(int $max_lifetime): int|false
    {
        $limite = time() - $max_lifetime;
        $stmt = $this->db->prepare('DELETE FROM sesion WHERE actualizado < ?');
        $stmt->bind_param('i', $limite);
        $stmt->execute();
        $eliminadas = $stmt->affected_rows;
        $stmt->close();
        return $eliminadas;
    }

    public function validateId(string $id): bool
    {
        $limite = time() - 1800;
        $stmt = $this->db->prepare('SELECT 1 FROM sesion WHERE id = ? AND actualizado >= ?');
        $stmt->bind_param('si', $id, $limite);
        $stmt->execute();
        $stmt->store_result();
        $valida = $stmt->num_rows === 1;
        $stmt->close();
        return $valida;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $actualizado = time();
        $stmt = $this->db->prepare('UPDATE sesion SET actualizado = ? WHERE id = ?');
        $stmt->bind_param('is', $actualizado, $id);
        $resultado = $stmt->execute();
        $stmt->close();
        return $resultado;
    }

    private function lockName(string $id): string
    {
        return 'sess:' . substr(hash('sha256', $id), 0, 59);
    }

    private function releaseLock(): void
    {
        if ($this->lockedId === null) {
            return;
        }

        $lock = $this->lockName($this->lockedId);
        $stmt = $this->db->prepare('SELECT RELEASE_LOCK(?)');
        $stmt->bind_param('s', $lock);
        $stmt->execute();
        $stmt->close();
        $this->lockedId = null;
    }
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', '1800');
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');

    $production = strtolower((string)(getenv('APP_ENV') ?: 'development')) === 'production';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $production,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    $handler = new MysqlSessionHandler();
    if (!session_set_save_handler($handler, true) || !session_start()) {
        throw new RuntimeException('No se pudo iniciar la sesión.');
    }

    $ahora = time();
    if (isset($_SESSION['ultima_actividad']) && $ahora - (int)$_SESSION['ultima_actividad'] > 1800) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['ultima_actividad'] = $ahora;
}
