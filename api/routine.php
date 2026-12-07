<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../classes/Routine.php';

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

// 2. Login kora thakte hobe
if (!is_logged_in()) {
    json_out(401, ['success' => false, 'message' => 'Please log in again.']);
}

// 3. CSRF token (header theke)
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    json_out(403, ['success' => false, 'message' => 'Invalid request. Please refresh the page.']);
}

$userId = (int)$_SESSION['user_id'];
$input  = json_decode(file_get_contents('php://input'), true);
$action = is_array($input) ? ($input['action'] ?? '') : '';

// Session ar lagbe na, lock chhere dilam (onno request atke thakbe na)
session_write_close();

if ($action !== 'toggle') {
    json_out(400, ['success' => false, 'message' => 'Unknown action.']);
}

$itemId = (int)($input['item_id'] ?? 0);
$date   = (string)($input['date'] ?? '');
$done   = !empty($input['done']);

// Tarikh sothik kina, ar shudhu ajke theke 7 din ager moddhe
$parsed = DateTime::createFromFormat('Y-m-d', $date);
$today  = date('Y-m-d');
$oldest = date('Y-m-d', strtotime('-7 days'));

if ($itemId <= 0 || !$parsed || $parsed->format('Y-m-d') !== $date || $date > $today || $date < $oldest) {
    json_out(422, ['success' => false, 'message' => 'You can only change today and the last 7 days.']);
}

try {
    $status = (new Routine())->setDone($itemId, $userId, $date, $done);

    if ($status === 'not_found') {
        json_out(404, ['success' => false, 'message' => 'Routine item not found.']);
    }
    if ($status === 'not_scheduled') {
        json_out(422, ['success' => false, 'message' => 'That item is not scheduled for that day.']);
    }

    json_out(200, ['success' => true, 'done' => $done]);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_out(500, ['success' => false, 'message' => 'Something went wrong, try again.']);
}