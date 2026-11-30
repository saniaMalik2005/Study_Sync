<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/DashboardStats.php';

require_login();

$userId     = (int)$_SESSION['user_id'];
$today      = date('Y-m-d');
$soonUntil  = date('Y-m-d', strtotime('+7 days'));
$weekStart  = date('Y-m-d', strtotime('monday this week'));
$weekEnd    = date('Y-m-d', strtotime('sunday this week'));

$counts       = ['pending' => 0, 'in_progress' => 0, 'completed' => 0];
$overdue      = 0;
$dueSoon      = [];
$sessions     = [];
$bySubject    = [];
$plannedMins  = 0;
$loadError    = false;

try {
    $stats       = new DashboardStats();
    $counts      = $stats->statusCounts($userId);
    $overdue     = $stats->overdueCount($userId, $today);
    $dueSoon     = $stats->dueSoon($userId, $soonUntil, 6);
    $sessions    = $stats->upcomingSessions($userId, $today, 5);
    $bySubject   = $stats->bySubject($userId);
    $plannedMins = $stats->plannedMinutes($userId, $weekStart, $weekEnd);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $loadError = true;
}

$total   = array_sum($counts);
$percent = $total > 0 ? (int)round($counts['completed'] / $total * 100) : 0;

// ---------- Chart er data ----------
$statusChart = [
    'labels' => ['Pending', 'In Progress', 'Completed'],
    'values' => [$counts['pending'], $counts['in_progress'], $counts['completed']],
];

$subjectMap = [];
foreach ($bySubject as $row) {
    $subjectMap[$row['subject_name']][$row['status']] = (int)$row['total'];
}
$subjectMap = array_slice($subjectMap, 0, 10, true);   // sorbocho 10 ta subject

$subjectChart = [
    'labels'      => array_map('strval', array_keys($subjectMap)),
    'pending'     => [],
    'in_progress' => [],
    'completed'   => [],
];
foreach ($subjectMap as $byStatus) {
    foreach (['pending', 'in_progress', 'completed'] as $key) {
        $subjectChart[$key][] = $byStatus[$key] ?? 0;
    }
}

// Somoy: 150 minute -> "2h 30m"
$studyHours = intdiv($plannedMins, 60);
$studyRest  = $plannedMins % 60;
$studyText  = $studyHours . 'h ' . $studyRest . 'm';

$priorityBadge = ['high' => 'danger', 'medium' => 'warning text-dark', 'low' => 'secondary'];

// Chart.js shudhu ei page e load hobe
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.js"></script>'
              . '<script src="' . BASE_URL . '/assets/js/charts.js"></script>';

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h2 class="mb-0">Welcome, <?= e($_SESSION['user_name']) ?>!</h2>
        <p class="text-muted mb-0"><?= e(date('l, d F Y')) ?></p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>/assignments.php" class="btn btn-primary">Assignments</a>
        <a href="<?= BASE_URL ?>/study-planner.php" class="btn btn-outline-primary">Study Planner</a>
    </div>
</div>

<?php if ($loadError): ?>
    <div class="alert alert-warning">Could not load some dashboard data. Please try again.</div>
<?php endif; ?>

<!-- Stat cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Pending</div>
                <div class="stat-number text-secondary"><?= (int)$counts['pending'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">In Progress</div>
                <div class="stat-number text-info"><?= (int)$counts['in_progress'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Completed</div>
                <div class="stat-number text-success"><?= (int)$counts['completed'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Overdue</div>
                <div class="stat-number text-danger"><?= (int)$overdue ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Progress -->
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="d-flex justify-content-between mb-2">
            <span class="fw-semibold">Overall progress</span>
            <span class="text-muted small">
                <?= (int)$counts['completed'] ?> of <?= (int)$total ?> completed
                &middot; Planned study this week: <strong><?= e($studyText) ?></strong>
            </span>
        </div>
        <div class="progress" role="progressbar" aria-label="Completed assignments"
             aria-valuenow="<?= $percent ?>" aria-valuemin="0" aria-valuemax="100" style="height: 22px;">
            <div class="progress-bar bg-success" style="width: <?= $percent ?>%;"><?= $percent ?>%</div>
        </div>
    </div>
</div>

<?php if ($total === 0 && !$loadError): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-body text-center py-5">
            <h5>No assignments yet</h5>
            <p class="text-muted">Add a subject, then add your first assignment to see charts here.</p>
            <a href="<?= BASE_URL ?>/subjects.php" class="btn btn-primary">Add a subject</a>
        </div>
    </div>
<?php else: ?>
    <!-- Charts -->
    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <h5 class="card-title">Assignments by status</h5>
                    <div class="chart-box">
                        <canvas id="statusChart" role="img"
                                aria-label="Doughnut chart of assignments by status"
                                data-chart="<?= e(json_encode($statusChart)) ?>"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <h5 class="card-title">Progress by subject</h5>
                    <div class="chart-box">
                        <canvas id="subjectChart" role="img"
                                aria-label="Stacked bar chart of assignments per subject"
                                data-chart="<?= e(json_encode($subjectChart)) ?>"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-4">

    <!-- Due soon -->
    <div class="col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h5 class="card-title">Due in the next 7 days</h5>

                <?php if (empty($dueSoon)): ?>
                    <p class="text-muted mb-0">Nothing due soon. Nice work!</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($dueSoon as $item): ?>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <a class="fw-semibold text-decoration-none"
                                       href="<?= BASE_URL ?>/assignments.php?edit=<?= (int)$item['id'] ?>">
                                        <?= e($item['title']) ?>
                                    </a>
                                    <div class="small text-muted"><?= e($item['subject_name']) ?></div>
                                </div>
                                <div class="text-end text-nowrap">
                                    <span class="badge bg-<?= $priorityBadge[$item['priority']] ?>"><?= e(ucfirst($item['priority'])) ?></span>
                                    <div class="small">
                                        <?= e(date('d M', strtotime($item['due_date']))) ?>
                                        <?php if ($item['due_date'] < $today): ?>
                                            <span class="badge bg-danger">Overdue</span>
                                        <?php elseif ($item['due_date'] === $today): ?>
                                            <span class="badge bg-primary">Today</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Upcoming sessions -->
    <div class="col-lg-5">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h5 class="card-title">Upcoming study sessions</h5>

                <?php if (empty($sessions)): ?>
                    <p class="text-muted mb-2">No study sessions planned.</p>
                    <a href="<?= BASE_URL ?>/study-planner.php" class="btn btn-sm btn-outline-primary">Plan one</a>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($sessions as $row): ?>
                            <li class="list-group-item px-0">
                                <div class="fw-semibold"><?= e($row['title']) ?></div>
                                <div class="small text-muted">
                                    <?= e($row['subject_name']) ?> &middot;
                                    <?= e(date('d M', strtotime($row['study_date']))) ?>,
                                    <?= e(date('g:i A', strtotime($row['start_time']))) ?>
                                    - <?= e(date('g:i A', strtotime($row['end_time']))) ?>
                                    <?php if ($row['study_date'] === $today): ?>
                                        <span class="badge bg-primary">Today</span>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>