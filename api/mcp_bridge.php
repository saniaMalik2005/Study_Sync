
<?php
require_once __DIR__ . '/../includes/functions.php';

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
    bridge_response(405, ['success' => false, 'message' => 'POST required.']);
}

if (!is_logged_in()) {
    bridge_response(401, ['success' => false, 'message' => 'Login required.']);
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (!in_array($origin, ['http://localhost', 'http://127.0.0.1'], true)) {
    bridge_response(403, ['success' => false, 'message' => 'Invalid origin.']);
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

if (
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $csrf)
) {
    bridge_response(403, ['success' => false, 'message' => 'Invalid CSRF token.']);
}

$secretFile = __DIR__ . '/../config/mcp_bridge_secret.json';

if (!is_file($secretFile)) {
    bridge_response(500, ['success' => false, 'message' => 'Bridge configuration missing.']);
}

$config = json_decode(file_get_contents($secretFile), true);
$secret = $config['secret'] ?? '';

if (!is_string($secret) || strlen($secret) < 32) {
    bridge_response(500, ['success' => false, 'message' => 'Invalid bridge configuration.']);
}

$payload = [
    'uid' => (int) $_SESSION['user_id'],
    'exp' => time() + 90,
    'nonce' => bin2hex(random_bytes(16)),
];

$encoded = rtrim(
    strtr(base64_encode(json_encode($payload)), '+/', '-_'),
    '='
);

$signature = hash_hmac('sha256', $encoded, $secret);

bridge_response(200, [
    'success' => true,
    'ticket' => $encoded . '.' . $signature,
    'expires_in' => 90,
]);
