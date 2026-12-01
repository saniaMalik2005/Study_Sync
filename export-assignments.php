<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/Assignment.php';

// Login chhara export hobe na
require_login();

$userId     = (int)$_SESSION['user_id'];
$priorities = ['low', 'medium', 'high'];
$statuses   = ['pending', 'in_progress', 'completed'];

// assignments.php er moto-i filter URL theke ashe (shob validate kore)
$filters = [
    'search'     => trim($_GET['search'] ?? ''),
    'subject_id' => (int)($_GET['subject_id'] ?? 0),
    'priority'   => in_array($_GET['priority'] ?? '', $priorities, true) ? $_GET['priority'] : '',
    'status'     => in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '',
];

// Age data ane, jate vul hole vanga file na namiye friendly message dekhano jay
try {
    $model = new Assignment();
    $rows  = $model->getAllForExport($userId, $filters, 5000);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    set_flash('danger', 'Could not export your assignments. Please try again.');
    redirect('assignments.php');
}

// Ar session lagbe na, lock chhere dilam
session_write_close();

// CSV injection theke bachar jonno: =, +, -, @ diye shuru hole samne ' boshe
function csv_safe(string $value): string
{
    if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

$today = date('Y-m-d');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="studysync-assignments-' . $today . '.csv"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');

// UTF-8 BOM: Excel e bangla/onno bhasha thik dekhabe
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, ['Title', 'Subject', 'Description', 'Priority', 'Due Date', 'Status', 'Overdue', 'Created'], ',', '"', '\\');

foreach ($rows as $row) {
    $overdue = $row['status'] !== 'completed' && $row['due_date'] < $today;

    fputcsv($out, [
        csv_safe($row['title']),
        csv_safe($row['subject_name']),
        csv_safe((string)($row['description'] ?? '')),
        ucfirst($row['priority']),
        $row['due_date'],
        ucwords(str_replace('_', ' ', $row['status'])),
        $overdue ? 'Yes' : 'No',
        $row['created_at'],
    ], ',', '"', '\\');
}

fclose($out);
exit;