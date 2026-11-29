<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../classes/Assignment.php';

header('Content-Type: application/json; charset=utf-8');

// JSON uttor pathanor ekta chhoto function
function json_response(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

// 1. Sudhu POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(405, ['success' => false, 'message' => 'Method not allowed.']);
}

// 2. Login kora thakte hobe
if (!is_logged_in()) {
    json_response(401, ['success' => false, 'message' => 'Please log in again.']);
}

// 3. CSRF token (header theke ashe)
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    json_response(403, ['success' => false, 'message' => 'Invalid request. Please refresh the page.']);
}

$userId = (int)$_SESSION['user_id'];

// Session ar lagbe na, tai lock chhere dilam (onno request atke thakbe na)
session_write_close();

// 4. JSON body porha
$input  = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';
$id     = (int)($input['id'] ?? 0);

if (!is_array($input) || $id <= 0) {
    json_response(400, ['success' => false, 'message' => 'Invalid request.']);
}

try {
    $model = new Assignment();

    // Ownership check: assignment ta ki ei user er?
    if (!$model->findForUser($id, $userId)) {
        json_response(404, ['success' => false, 'message' => 'Assignment not found.']);
    }

    if ($action === 'update_status') {
        $status = $input['status'] ?? '';
        if (!in_array($status, ['pending', 'in_progress', 'completed'], true)) {
            json_response(422, ['success' => false, 'message' => 'Invalid status.']);
        }

        $model->updateStatus($id, $userId, $status);
        json_response(200, ['success' => true, 'message' => 'Status updated.', 'status' => $status]);
    }

    if ($action === 'delete') {
        $model->delete($id, $userId);
        json_response(200, ['success' => true, 'message' => 'Assignment deleted.']);
    }

    json_response(400, ['success' => false, 'message' => 'Unknown action.']);

} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_response(500, ['success' => false, 'message' => 'Something went wrong, try again.']);
}