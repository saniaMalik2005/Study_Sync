
<?php
date_default_timezone_set('Asia/Dhaka');

require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../includes/errors.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../classes/Subject.php';
require_once __DIR__ . '/../classes/Assignment.php';
require_once __DIR__ . '/../classes/DashboardStats.php';
require_once __DIR__ . '/../classes/Workload.php';

function out(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(int $code, string $message): void
{
    out($code, ['success' => false, 'message' => $message]);
}

function find_subject(array $subjects, string $name): ?array
{
    $name = mb_strtolower(trim($name));

    foreach ($subjects as $s) {
        if (mb_strtolower($s['subject_name']) === $name) {
            return $s;
        }
    }

    return null;
}

function subject_names(array $subjects): string
{
    return implode(', ', array_map(
        fn($s) => $s['subject_name'],
        $subjects
    ));
}

// Only POST requests are allowed.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'Method not allowed.');
}

// Read JSON request body.
$in = json_decode(file_get_contents('php://input'), true);

if (!is_array($in)) {
    fail(400, 'Invalid request body.');
}

// =====================================================
// AUTHENTICATION
// Signed browser ticket + database session validation.
// Static API token authentication is disabled.
// =====================================================

$token = trim($_SERVER['HTTP_X_API_TOKEN'] ?? '');
$ticket = trim($_SERVER['HTTP_X_STUDYSYNC_BRIDGE'] ?? '');

if ($token !== '') {
    fail(401, 'Static API token authentication is disabled. Sign in through StudySync.');
}

if ($ticket === '') {
    fail(401, 'Authentication required. Open StudySync and sign in first.');
}

$parts = explode('.', $ticket, 2);

if (count($parts) !== 2) {
    fail(401, 'Invalid bridge ticket.');
}

[$encoded, $signature] = $parts;

$secretFile = __DIR__ . '/../config/mcp_bridge_secret.json';

if (!is_file($secretFile)) {
    fail(500, 'Bridge configuration missing.');
}

$config = json_decode(file_get_contents($secretFile), true);
$secret = $config['secret'] ?? '';

if (!is_string($secret) || strlen($secret) < 32) {
    fail(500, 'Invalid bridge configuration.');
}

// Verify ticket signature.
$expectedSignature = hash_hmac('sha256', $encoded, $secret);

if (!hash_equals($expectedSignature, $signature)) {
    fail(401, 'Invalid bridge signature.');
}

// Decode ticket payload.
$base64 = strtr($encoded, '-_', '+/');
$base64 .= str_repeat('=', (4 - strlen($base64) % 4) % 4);

$decoded = base64_decode($base64, true);

$ticketData = $decoded !== false
    ? json_decode($decoded, true)
    : null;

if (!is_array($ticketData)) {
    fail(401, 'Invalid bridge payload.');
}

$ticketUserId = $ticketData['uid'] ?? 0;
$bridgeId = $ticketData['bid'] ?? '';
$expires = $ticketData['exp'] ?? 0;
$nonce = $ticketData['nonce'] ?? '';

// Validate all ticket fields.
if (
    !is_int($ticketUserId) ||
    $ticketUserId <= 0 ||
    !is_string($bridgeId) ||
    !preg_match('/^[a-f0-9]{64}$/', $bridgeId) ||
    !is_int($expires) ||
    $expires <= time() ||
    $expires > time() + 90 ||
    !is_string($nonce) ||
    !preg_match('/^[a-f0-9]{32}$/', $nonce)
) {
    fail(401, 'Bridge ticket expired or invalid.');
}

// Verify that the browser session still exists and is active.
try {
    $db = Database::getConnection();

    $sessionCheck = $db->prepare(
        "SELECT user_id
         FROM mcp_bridge_sessions
         WHERE id = ?
           AND user_id = ?
           AND revoked_at IS NULL
           AND expires_at > UTC_TIMESTAMP()
         LIMIT 1"
    );

    $sessionCheck->execute([$bridgeId, $ticketUserId]);

    $sessionUserId = $sessionCheck->fetchColumn();

    if ($sessionUserId === false) {
        fail(
            401,
            'Browser session expired or revoked. Sign in to StudySync again.'
        );
    }

    $userId = (int) $sessionUserId;

} catch (Throwable $e) {
    error_log('MCP authentication error: ' . $e->getMessage());
    fail(503, 'Could not verify browser session.');
}

// =====================================================
// EXISTING MCP TOOLS - ORIGINAL FUNCTIONALITY PRESERVED
// =====================================================

$action = (string)($in['action'] ?? '');

$priorities = ['low', 'medium', 'high'];
$statuses = ['pending', 'in_progress', 'completed'];
$today = date('Y-m-d');

try {
    $subjectModel = new Subject();
    $assignmentModel = new Assignment();

    switch ($action) {

        // ---------- List subjects ----------
        case 'list_subjects':
            $subjects = $subjectModel->getAllByUser($userId);

            out(200, [
                'success' => true,
                'data' => [
                    'subjects' => array_map(fn($s) => [
                        'name' => $s['subject_name'],
                        'description' => (string)($s['description'] ?? ''),
                    ], $subjects)
                ]
            ]);

        // ---------- List assignments ----------
        case 'list_assignments':
            $subjects = $subjectModel->getAllByUser($userId);

            $filters = [
                'search' => trim((string)($in['search'] ?? '')),
                'subject_id' => 0,
                'priority' => '',
                'status' => ''
            ];

            $status = (string)($in['status'] ?? '');

            if ($status !== '') {
                if (!in_array($status, $statuses, true)) {
                    fail(422, 'status must be one of: ' . implode(', ', $statuses));
                }

                $filters['status'] = $status;
            }

            $priority = (string)($in['priority'] ?? '');

            if ($priority !== '') {
                if (!in_array($priority, $priorities, true)) {
                    fail(422, 'priority must be one of: ' . implode(', ', $priorities));
                }

                $filters['priority'] = $priority;
            }

            $subjectName = trim((string)($in['subject'] ?? ''));

            if ($subjectName !== '') {
                $found = find_subject($subjects, $subjectName);

                if (!$found) {
                    fail(422, 'Unknown subject. Your subjects: ' . subject_names($subjects));
                }

                $filters['subject_id'] = (int)$found['id'];
            }

            $limit = max(1, min(50, (int)($in['limit'] ?? 20)));

            $total = $assignmentModel->countFiltered($userId, $filters);
            $rows = $assignmentModel->getFiltered($userId, $filters, $limit, 0);

            out(200, [
                'success' => true,
                'data' => [
                    'total_matching' => $total,
                    'returned' => count($rows),
                    'assignments' => array_map(fn($a) => [
                        'id' => (int)$a['id'],
                        'title' => $a['title'],
                        'subject' => $a['subject_name'],
                        'priority' => $a['priority'],
                        'status' => $a['status'],
                        'due_date' => $a['due_date'],
                        'overdue' => $a['status'] !== 'completed' && $a['due_date'] < $today,
                        'description' => mb_substr((string)($a['description'] ?? ''), 0, 300),
                    ], $rows),
                ]
            ]);

        // ---------- Upcoming deadlines ----------
        case 'upcoming_deadlines':
            $days = max(1, min(30, (int)($in['days'] ?? 7)));
            $until = date('Y-m-d', strtotime('+' . $days . ' days'));

            $rows = (new DashboardStats())->dueSoon($userId, $until, 50);

            out(200, [
                'success' => true,
                'data' => [
                    'today' => $today,
                    'until' => $until,
                    'deadlines' => array_map(fn($a) => [
                        'id' => (int)$a['id'],
                        'title' => $a['title'],
                        'subject' => $a['subject_name'],
                        'priority' => $a['priority'],
                        'status' => $a['status'],
                        'due_date' => $a['due_date'],
                        'days_left' => (int)round(
                            (strtotime($a['due_date']) - strtotime($today)) / 86400
                        ),
                    ], $rows),
                ]
            ]);

        // ---------- Workload alerts ----------
        case 'crunch_alerts':
            $alerts = (new Workload())->crunchDays($userId, $today, 14);

            out(200, [
                'success' => true,
                'data' => [
                    'note' => 'Minutes are rough estimates: high=120, medium=60, low=30 per assignment.',
                    'alerts' => array_map(fn($al) => [
                        'date' => $al['date'],
                        'days_until' => $al['days_until'],
                        'assignments_due' => $al['count'],
                        'titles' => array_map(fn($i) => $i['title'], $al['items']),
                        'needed_minutes' => $al['needed'],
                        'planned_minutes' => $al['planned'],
                        'missing_minutes' => $al['gap'],
                        'level' => $al['level'] === 'danger' ? 'urgent' : 'warning',
                    ], $alerts),
                ]
            ]);

        // ---------- Add assignment ----------
        case 'add_assignment':
            $title = trim((string)($in['title'] ?? ''));
            $description = trim((string)($in['description'] ?? ''));
            $priority = (string)($in['priority'] ?? 'medium');
            $dueDate = trim((string)($in['due_date'] ?? ''));
            $subjectName = trim((string)($in['subject'] ?? ''));

            if ($title === '' || mb_strlen($title) > 200) {
                fail(422, 'title is required and must be 200 characters or less.');
            }

            if (mb_strlen($description) > 2000) {
                fail(422, 'description must be 2000 characters or less.');
            }

            if (!in_array($priority, $priorities, true)) {
                fail(422, 'priority must be one of: ' . implode(', ', $priorities));
            }

            $date = DateTime::createFromFormat('Y-m-d', $dueDate);

            if (!$date || $date->format('Y-m-d') !== $dueDate) {
                fail(422, 'due_date must look like 2026-12-31.');
            }

            $subjects = $subjectModel->getAllByUser($userId);
            $found = find_subject($subjects, $subjectName);

            if (!$found) {
                fail(422, 'Unknown subject. Your subjects: ' . subject_names($subjects));
            }

            $all = $assignmentModel->countFiltered($userId, [
                'search' => '',
                'subject_id' => 0,
                'priority' => '',
                'status' => ''
            ]);

            if ($all >= 2000) {
                fail(422, 'Assignment limit reached.');
            }

            $assignmentModel->create(
                $userId,
                (int)$found['id'],
                $title,
                $description,
                $priority,
                $dueDate,
                'pending'
            );

            out(200, [
                'success' => true,
                'data' => [
                    'message' => 'Added "' . $title . '" to ' .
                        $found['subject_name'] . ', due ' . $dueDate . '.'
                ]
            ]);

        // ---------- Update assignment status ----------
        case 'set_assignment_status':
            $id = (int)($in['assignment_id'] ?? 0);
            $status = (string)($in['status'] ?? '');

            if ($id <= 0 || !in_array($status, $statuses, true)) {
                fail(422, 'assignment_id and a valid status (' . implode(', ', $statuses) . ') are required.');
            }

            $item = $assignmentModel->findForUser($id, $userId);

            if (!$item) {
                fail(404, 'Assignment not found.');
            }

            $assignmentModel->updateStatus($id, $userId, $status);

            out(200, [
                'success' => true,
                'data' => [
                    'message' => '"' . $item['title'] . '" is now ' . $status . '.'
                ]
            ]);

        // ---------- Delete assignment through MCP ----------
        case 'delete_assignment':
            $id = (int)($in['assignment_id'] ?? 0);

            if ($id <= 0) {
                fail(422, 'A valid assignment_id is required.');
            }

            $item = $assignmentModel->findForUser($id, $userId);

            if (!$item) {
                fail(404, 'Assignment not found.');
            }

            if (!$assignmentModel->delete($id, $userId)) {
                fail(500, 'Assignment could not be deleted.');
            }

            out(200, [
                'success' => true,
                'data' => [
                    'message' => 'Assignment "' . $item['title'] . '" deleted successfully.'
                ]
            ]);

        // ---------- Study summary ----------
        case 'study_summary':
            $stats = new DashboardStats();

            $counts = $stats->statusCounts($userId);
            $overdue = $stats->overdueCount($userId, $today);
            $total = array_sum($counts);

            out(200, [
                'success' => true,
                'data' => [
                    'total' => $total,
                    'pending' => $counts['pending'],
                    'in_progress' => $counts['in_progress'],
                    'completed' => $counts['completed'],
                    'overdue' => $overdue,
                    'completion_percentage' => $total > 0
                        ? round(($counts['completed'] / $total) * 100, 1)
                        : 0,
                ]
            ]);

        // ---------- Study recommendations ----------
        case 'study_recommendations':
            $filters = [
                'search' => '',
                'subject_id' => 0,
                'priority' => '',
                'status' => ''
            ];

            $rows = $assignmentModel->getFiltered($userId, $filters, 2000, 0);

            $rows = array_values(array_filter($rows, fn($a) =>
                $a['status'] !== 'completed'
            ));

            $priorityOrder = [
                'high' => 1,
                'medium' => 2,
                'low' => 3
            ];

            usort($rows, function ($a, $b) use ($today, $priorityOrder) {
                $aOverdue = $a['due_date'] < $today;
                $bOverdue = $b['due_date'] < $today;

                if ($aOverdue !== $bOverdue) {
                    return $aOverdue ? -1 : 1;
                }

                $dateCompare = strcmp($a['due_date'], $b['due_date']);

                if ($dateCompare !== 0) {
                    return $dateCompare;
                }

                return ($priorityOrder[$a['priority']] ?? 2)
                    <=> ($priorityOrder[$b['priority']] ?? 2);
            });

            $recommendations = [];

            foreach (array_slice($rows, 0, 5) as $a) {
                $daysLeft = (int)round(
                    (strtotime($a['due_date']) - strtotime($today)) / 86400
                );

                if ($daysLeft < 0) {
                    $reason = 'This assignment is overdue. Complete it as soon as possible.';
                } elseif ($daysLeft === 0) {
                    $reason = 'This assignment is due today.';
                } elseif ($daysLeft <= 2) {
                    $reason = 'The deadline is very close.';
                } elseif ($a['priority'] === 'high') {
                    $reason = 'This assignment has high priority.';
                } else {
                    $reason = 'Work on this assignment according to its deadline.';
                }

                $recommendations[] = [
                    'id' => (int)$a['id'],
                    'title' => $a['title'],
                    'subject' => $a['subject_name'],
                    'priority' => $a['priority'],
                    'status' => $a['status'],
                    'due_date' => $a['due_date'],
                    'days_left' => $daysLeft,
                    'reason' => $reason,
                ];
            }

            out(200, [
                'success' => true,
                'data' => [
                    'recommendations' => $recommendations,
                    'note' => 'Recommendations are based on due dates and assignment priority.'
                ]
            ]);

        default:
            fail(400, 'Unknown action.');
    }

} catch (PDOException $ex) {
    error_log($ex->getMessage());
    fail(500, 'Something went wrong, try again.');
}
