<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../classes/Preferences.php';

header('Content-Type: application/json; charset=utf-8');

function json_out(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

// 1. Sudhu POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(405, ['success' => false, 'message' => 'Method not allowed.']);
}

// 2. CSRF token (header theke). Login na thakleo kaj kore, tai login check nei
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    json_out(403, ['success' => false, 'message' => 'Invalid request. Please refresh the page.']);
}

// 3. Theme ta sothik kina
$input = json_decode(file_get_contents('php://input'), true);
$theme = is_array($input) ? ($input['theme'] ?? '') : '';

if (!in_array($theme, ['light', 'dark'], true)) {
    json_out(422, ['success' => false, 'message' => 'Invalid theme.']);
}

$userId = is_logged_in() ? (int)$_SESSION['user_id'] : 0;

if ($userId > 0) {
    $_SESSION['theme'] = $theme;
}

// Session er kaj shesh, lock chhere dilam
session_write_close();

// Cookie: login na kora (guest) der jonno, ar login er age-o mone rakhe
setcookie('theme', $theme, [
    'expires'  => time() + 60 * 60 * 24 * 365,
    'path'     => '/',
    'samesite' => 'Lax',
]);

// Login kora thakle database e-o rakhi
if ($userId > 0) {
    try {
        (new Preferences())->setTheme($userId, $theme);
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        json_out(500, ['success' => false, 'message' => 'Something went wrong, try again.']);
    }
}

json_out(200, ['success' => true, 'theme' => $theme]);