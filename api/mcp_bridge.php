<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../classes/Database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

function bridge_response(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    bridge_response(405, [
        'success' => false,
        'message' => 'POST required.'
    ]);
}

if (!is_logged_in()) {
    bridge_response(401, [
        'success' => false,
        'message' => 'Login required.'
    ]);
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (!in_array($origin, [
    'http://localhost',
    'http://127.0.0.1'
], true)) {
    bridge_response(403, [
        'success' => false,
        'message' => 'Invalid origin.'
    ]);
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($csrf) ||
    !hash_equals($_SESSION['csrf_token'], $csrf)
) {
    bridge_response(403, [
        'success' => false,
        'message' => 'Invalid CSRF token.'
    ]);
}

$secretFile = __DIR__ . '/../config/mcp_bridge_secret.json';

if (!is_file($secretFile)) {
    bridge_response(500, [
        'success' => false,
        'message' => 'Bridge configuration missing.'
    ]);
}

$config = json_decode(
    file_get_contents($secretFile),
    true
);

$secret = $config['secret'] ?? '';

if (!is_string($secret) || strlen($secret) < 32) {
    bridge_response(500, [
        'success' => false,
        'message' => 'Invalid bridge configuration.'
    ]);
}

$userId = (int) $_SESSION['user_id'];

if ($userId < 1) {
    bridge_response(401, [
        'success' => false,
        'message' => 'Invalid user session.'
    ]);
}

try {
    $db = Database::getConnection();

    $bridgeId = $_SESSION['mcp_bridge_id'] ?? '';

    $validSession = false;

    if (
        is_string($bridgeId) &&
        preg_match('/^[a-f0-9]{64}$/', $bridgeId)
    ) {
        $check = $db->prepare(
            "SELECT id
             FROM mcp_bridge_sessions
             WHERE id = ?
               AND user_id = ?
               AND revoked_at IS NULL
               AND expires_at > UTC_TIMESTAMP()
             LIMIT 1"
        );

        $check->execute([$bridgeId, $userId]);
        $validSession = (bool) $check->fetchColumn();
    }

    if (!$validSession) {
        $bridgeId = bin2hex(random_bytes(32));

        $insert = $db->prepare(
            "INSERT INTO mcp_bridge_sessions
                (id, user_id, created_at, last_seen_at, expires_at)
             VALUES
                (?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(),
                 DATE_ADD(UTC_TIMESTAMP(), INTERVAL 90 SECOND))"
        );

        $insert->execute([$bridgeId, $userId]);

        $_SESSION['mcp_bridge_id'] = $bridgeId;
    } else {
        $renew = $db->prepare(
            "UPDATE mcp_bridge_sessions
             SET last_seen_at = UTC_TIMESTAMP(),
                 expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 90 SECOND)
             WHERE id = ?
               AND user_id = ?
               AND revoked_at IS NULL"
        );

        $renew->execute([$bridgeId, $userId]);

        if ($renew->rowCount() !== 1) {
            unset($_SESSION['mcp_bridge_id']);

            bridge_response(503, [
                'success' => false,
                'message' => 'Could not renew bridge session. Please retry.'
            ]);
        }
    }

    $payload = [
        'uid' => $userId,
        'bid' => $bridgeId,
        'exp' => time() + 90,
        'nonce' => bin2hex(random_bytes(16))
    ];

    $encoded = rtrim(
        strtr(
            base64_encode(json_encode($payload)),
            '+/',
            '-_'
        ),
        '='
    );

    $signature = hash_hmac(
        'sha256',
        $encoded,
        $secret
    );

    bridge_response(200, [
        'success' => true,
        'ticket' => $encoded . '.' . $signature,
        'expires_in' => 90
    ]);

} catch (Throwable $e) {
    error_log('MCP bridge error: ' . $e->getMessage());

    bridge_response(503, [
        'success' => false,
        'message' => 'Bridge session could not be created.'
    ]);
}
