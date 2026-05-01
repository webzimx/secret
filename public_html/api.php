<?php
declare(strict_types=1);

require __DIR__ . '/../lib/Storage.php';
require __DIR__ . '/../lib/Limiter.php';

$config = require __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$ip = clientIp($config);

function fail(int $code, string $msg): void
{
    http_response_code($code);
    echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function clientIp(array $config): string
{
    if (!empty($config['trust_cloudflare']) && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $cfIp = (string) $_SERVER['HTTP_CF_CONNECTING_IP'];
        if (filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return $cfIp;
        }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

try {
    $storage = new Storage(
        $config['storage_path'],
        $config['max_payload_bytes'],
        $config['max_total_secrets'] ?? 0
    );

    if ($method === 'POST') {
        $limiter = new Limiter($config['rate_path'], $config['rate_limit_creates_per_hour']);
        if (!$limiter->check($ip)) {
            fail(429, 'Demasiadas solicitudes. Intenta más tarde.');
        }

        $raw = (string) file_get_contents('php://input');
        if (strlen($raw) > $config['max_payload_bytes']) {
            fail(413, 'El contenido es demasiado grande.');
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['ct']) || empty($data['iv']) || empty($data['ah'])) {
            fail(400, 'Solicitud inválida.');
        }

        $ttl = (int) ($data['ttl'] ?? $config['default_ttl']);
        if (!isset($config['allowed_ttls'][$ttl])) {
            fail(400, 'Caducidad inválida.');
        }

        $views = (int) ($data['views'] ?? 1);
        if (!in_array($views, $config['allowed_views'], true)) {
            fail(400, 'Número de lecturas inválido.');
        }

        // Validación ligera del formato base64 (sin descifrar nada).
        if (!preg_match('/^[A-Za-z0-9+\/=]+$/', $data['ct']) ||
            !preg_match('/^[A-Za-z0-9+\/=]+$/', $data['iv'])) {
            fail(400, 'Formato de cifrado inválido.');
        }

        // El auth_hash es SHA-256 → 32 bytes → 44 chars en base64 (con padding).
        if (strlen($data['ah']) !== 44 || !preg_match('/^[A-Za-z0-9+\/]{43}=$/', $data['ah'])) {
            fail(400, 'Formato de autenticación inválido.');
        }

        try {
            $id = $storage->create([
                'ct' => $data['ct'],
                'iv' => $data['iv'],
                'pw' => !empty($data['pw']),
                'ah' => $data['ah'],
            ], $ttl, $views);
        } catch (RuntimeException $e) {
            // Caso típico: tope global alcanzado.
            fail(503, $e->getMessage());
        }

        echo json_encode(['id' => $id]);
        exit;
    }

    if ($method === 'GET') {
        $id = (string) ($_GET['id'] ?? '');

        if (!empty($_GET['meta'])) {
            $meta = $storage->peek($id);
            if ($meta === null) fail(404, 'No encontrado o expirado.');
            echo json_encode($meta);
            exit;
        }

        $data = $storage->fetch($id);
        if ($data === null) fail(404, 'No encontrado o ya consumido.');
        echo json_encode($data);
        exit;
    }

    if ($method === 'DELETE') {
        $id = (string) ($_GET['id'] ?? '');

        // El auth_hash viaja en el body para que NO quede en logs de Apache
        // (que sí registran query strings).
        $raw  = (string) file_get_contents('php://input');
        $body = json_decode($raw, true);
        $auth = is_array($body) ? (string) ($body['auth'] ?? '') : '';

        if ($auth === '' || strlen($auth) !== 44 || !preg_match('/^[A-Za-z0-9+\/]{43}=$/', $auth)) {
            fail(400, 'Falta autenticación.');
        }

        if (!$storage->burn($id, $auth)) {
            // No revelamos si fue id no-existente o auth incorrecta.
            fail(404, 'No se pudo borrar.');
        }

        echo json_encode(['ok' => true]);
        exit;
    }

    fail(405, 'Método no permitido.');
} catch (Throwable $e) {
    fail(500, 'Error interno.');
}
