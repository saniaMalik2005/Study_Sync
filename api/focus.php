<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../classes/FocusLog.php';
require_once __DIR__ . '/../classes/Subject.php';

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

try {
    // ---------- Timer shuru ----------
    if ($action === 'start') {
        $minutes   = (int)($input['minutes'] ?? 0);
        $subjectId = (int)($input['subject_id'] ?? 0);

        if ($minutes < 1 || $minutes > 180) {
            json_out(422, ['success' => false, 'message' => 'Choose between 1 and 180 minutes.']);
        }

        // Subject ta ki sotti-i ei user er? (ownership check)
        if ($subjectId > 0 && !(new Subject())->findForUser($subjectId, $userId)) {
            json_out(422, ['success' => false, 'message' => 'Please choose one of your subjects.']);
        }

        // Server shuruor somoy mone rakhe: pore ekhane theke-i jachai hobe
        $_SESSION['focus_run'] = [
            'start'      => time(),
            'minutes'    => $minutes,
            'subject_id' => $subjectId > 0 ? $subjectId : null,
        ];

        json_out(200, ['success' => true, 'minutes' => $minutes]);
    }

    // ---------- Timer bondho (jomano hobe na) ----------
    if ($action === 'cancel') {
        unset($_SESSION['focus_run']);
        json_out(200, ['success' => true]);
    }

    // ---------- Timer sesh: server nijer hishab kore dekhe ----------
    if ($action === 'finish') {
        $run = $_SESSION['focus_run'] ?? null;

        if (!is_array($run)) {
            json_out(409, ['success' => false, 'message' => 'No running timer was found.']);
        }

        $elapsed = time() - (int)$run['start'];
        $needed  = (int)$run['minutes'] * 60;

        // Shomoy ekhono hoyni (5 second er chhut dilam, clock er pharak er jonno)
        if ($elapsed < $needed - 5) {
            json_out(422, [
                'success'   => false,
                'message'   => 'The timer is not finished yet.',
                'remaining' => $needed - $elapsed,
            ]);
        }

        // Ekbar-i jomano jay (double click ba duto tab e duibar hobe na)
        unset($_SESSION['focus_run']);
        session_write_close();

        // Onek age sesh hoye gele (2 ghonta+) ar ganbo na
        if ($elapsed > $needed + 7200) {
            json_out(410, ['success' => false, 'message' => 'That timer expired too long ago to be saved.']);
        }

        (new FocusLog())->create($userId, $run['subject_id'], (int)$run['minutes'], date('Y-m-d'));

        json_out(200, [
            'success' => true,
            'message' => 'Nice work! ' . (int)$run['minutes'] . ' minutes of focus saved.',
        ]);
    }

    json_out(400, ['success' => false, 'message' => 'Unknown action.']);

} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_out(500, ['success' => false, 'message' => 'Something went wrong, try again.']);
}