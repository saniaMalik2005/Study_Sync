
<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/DashboardStats.php';
require_once __DIR__ . '/classes/Workload.php';

require_login();

function dash_when(int $days): string
{
    if ($days <= 0) {
        return 'Today';
    }
    return $days === 1 ? 'Tomorrow' : 'In ' . $days . ' days';
}

function dash_minutes(int $m): string
{
    $h = intdiv($m, 60);
    $r = $m % 60;

    if ($h > 0) {
        return $r > 0 ? $h . 'h ' . $r . 'm' : $h . 'h';
    }

    return $r . 'm';
}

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
$alerts       = [];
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

try {
    $alerts = (new Workload())->crunchDays($userId, $today, 14);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
}

$alertsShown = array_slice($alerts, 0, 4);
$alertsMore  = count($alerts) - count($alertsShown);

$total   = array_sum($counts);
$percent = $total > 0 ? (int)round($counts['completed'] / $total * 100) : 0;

$statusChart = [
    'labels' => ['Pending', 'In Progress', 'Completed'],
    'values' => [$counts['pending'], $counts['in_progress'], $counts['completed']],
];

$subjectMap = [];

foreach ($bySubject as $row) {
    $subjectMap[$row['subject_name']][$row['status']] = (int)$row['total'];
}

$subjectMap = array_slice($subjectMap, 0, 10, true);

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

$studyText = dash_minutes($plannedMins);

$priorityBadge = [
    'high'   => 'danger',
    'medium' => 'warning text-dark',
    'low'    => 'secondary'
];

$statCards = [
    ['Pending',     $counts['pending'],     'bi-hourglass-split',      'pending'],
    ['In Progress', $counts['in_progress'], 'bi-arrow-repeat',         'info'],
    ['Completed',   $counts['completed'],   'bi-check2-circle',        'success'],
    ['Overdue',     $overdue,               'bi-exclamation-triangle', 'danger'],
];

$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.js"></script>'
              . '<script src="' . BASE_URL . '/assets/js/charts.js"></script>';

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>/assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/assets/css/dashboard.css') ?>">

<div class="dashboard-page">

    <!-- Welcome Hero -->
    <section class="dashboard-welcome mb-4">
        <div class="welcome-content">
            <div class="welcome-label">
                <i class="bi bi-stars"></i> YOUR PERSONAL STUDY SPACE
            </div>

            <h2>Welcome back, <?= e($_SESSION['user_name']) ?>!</h2>

            <p><?= e(date('l, d F Y')) ?> · Let's make today productive.</p>

            <div class="welcome-actions">
                <a href="<?= BASE_URL ?>/assignments.php" class="btn dashboard-btn-primary">
                    <i class="bi bi-list-check me-2"></i>Assignments
                </a>

                <a href="<?= BASE_URL ?>/study-planner.php" class="btn dashboard-btn-secondary">
                    <i class="bi bi-calendar-event me-2"></i>Study Planner
                </a>
            </div>
        </div>

        <div class="welcome-decoration" aria-hidden="true">
            <div class="welcome-orbit orbit-one"></div>
            <div class="welcome-orbit orbit-two"></div>
            <div class="welcome-orbit orbit-three"></div>
            <i class="bi bi-mortarboard-fill welcome-cap"></i>
            <span class="welcome-spark spark-one">✦</span>
            <span class="welcome-spark spark-two">✧</span>
        </div>
    </section>

    <?php if ($loadError): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-circle me-2"></i>
            Could not load some dashboard data. Please try again.
        </div>
    <?php endif; ?>

    <!-- Crunch Week Alerts -->
    <?php if (!empty($alertsShown)): ?>
        <div class="card dashboard-alert-card mb-4">
            <div class="card-body">

                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="dashboard-section-icon alert-icon">
                        <i class="bi bi-lightning-charge-fill"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-1">Crunch-week alert</h5>
                        <small class="text-muted">Work is piling up faster than your planned study time.</small>
                    </div>
                </div>

                <?php foreach ($alertsShown as $al): ?>
                    <?php
                    $titles = array_map(fn($i) => $i['title'], array_slice($al['items'], 0, 3));
                    $more = count($al['items']) - count($titles);
                    ?>

                    <div class="alert alert-<?= e($al['level']) ?> mb-2">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <div>
                                <strong><?= e(dash_when($al['days_until'])) ?></strong>
                                <span class="opacity-75">&middot; <?= e(date('D, d M', strtotime($al['date']))) ?></span>

                                <div class="small mt-1">
                                    <?= (int)$al['count'] ?> due:
                                    <?= e(implode(', ', $titles)) ?><?= $more > 0 ? e(' +' . $more . ' more') : '' ?>
                                </div>
                            </div>

                            <div class="text-end small">
                                Needs about <strong><?= e(dash_minutes($al['needed'])) ?></strong>,
                                planned <strong><?= e(dash_minutes($al['planned'])) ?></strong>
                                <div class="fw-semibold">Add about <?= e(dash_minutes($al['gap'])) ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                    <small class="text-muted">
                        Estimates: High ≈ 2h, Medium ≈ 1h, Low ≈ 30m per assignment.
                        <?= $alertsMore > 0 ? e('+ ' . $alertsMore . ' more day(s) not shown.') : '' ?>
                    </small>

                    <a href="<?= BASE_URL ?>/study-planner.php" class="btn btn-sm btn-primary">
                        <i class="bi bi-calendar-plus me-1"></i>Plan study time
                    </a>
                </div>

            </div>
        </div>

    <?php elseif ($total > 0 && !$loadError): ?>

        <div class="alert alert-success d-flex align-items-center gap-2 mb-4">
            <i class="bi bi-shield-check fs-5"></i>
            <span>No crunch days in the next 14 days. You are on track.</span>
        </div>

    <?php endif; ?>

    <!-- Statistics -->
    <div class="dashboard-section-heading">
        <div>
            <span class="dashboard-eyebrow">OVERVIEW</span>
            <h4>Your study statistics</h4>
        </div>
        <span class="dashboard-live-label">
            <span class="live-dot"></span> Live overview
        </span>
    </div>

    <div class="row g-3 mb-4 dashboard-stat-grid">

        <?php foreach ($statCards as [$label, $value, $icon, $tone]): ?>
            <div class="col-6 col-lg-3">
                <div class="card dashboard-stat-card stat-<?= e($tone) ?> h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="dashboard-stat-label"><?= e($label) ?></div>
                                <div class="stat-number"><?= (int)$value ?></div>
                            </div>

                            <div class="dashboard-stat-icon">
                                <i class="bi <?= e($icon) ?>"></i>
                            </div>
                        </div>

                        <div class="dashboard-stat-bottom">
                            <span><?= e($label) ?> assignments</span>
                            <i class="bi bi-arrow-up-right"></i>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

    </div>

    <!-- Overall Progress -->
    <div class="card dashboard-progress-card mb-4">
        <div class="card-body">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="dashboard-section-icon progress-icon">
                        <i class="bi bi-graph-up-arrow"></i>
                    </div>

                    <div>
                        <h5 class="card-title mb-1">Overall progress</h5>
                        <small class="text-muted">Keep moving forward, one task at a time.</small>
                    </div>
                </div>

                <div class="dashboard-progress-percent"><?= $percent ?>%</div>
            </div>

            <div class="progress dashboard-progress-bar"
                 role="progressbar"
                 aria-label="Completed assignments"
                 aria-valuenow="<?= $percent ?>"
                 aria-valuemin="0"
                 aria-valuemax="100">

                <div class="progress-bar"
                     style="width: <?= $percent ?>%;">
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between gap-2 mt-3">
                <span class="text-muted small">
                    <strong><?= (int)$counts['completed'] ?></strong> of
                    <strong><?= (int)$total ?></strong> assignments completed
                </span>

                <span class="text-muted small">
                    <i class="bi bi-clock me-1"></i>
                    Planned this week: <strong><?= e($studyText) ?></strong>
                </span>
            </div>

        </div>
    </div>

    <!-- Empty State -->
    <?php if ($total === 0 && !$loadError): ?>

        <div class="card mb-4 dashboard-empty-card">
            <div class="card-body text-center py-5">
                <div class="dashboard-empty-icon">
                    <i class="bi bi-rocket-takeoff"></i>
                </div>

                <h4>Ready to start your journey?</h4>
                <p class="text-muted">Add a subject, then create your first assignment to see your progress here.</p>

                <a href="<?= BASE_URL ?>/subjects.php" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-2"></i>Add your first subject
                </a>
            </div>
        </div>

    <?php else: ?>

        <!-- Charts -->
        <div class="dashboard-section-heading">
            <div>
                <span class="dashboard-eyebrow">ANALYTICS</span>
                <h4>Performance insights</h4>
            </div>
        </div>

        <div class="row g-4 mb-4">

            <div class="col-lg-5">
                <div class="card dashboard-chart-card h-100">
                    <div class="card-body">
                        <div class="dashboard-card-heading">
                            <div>
                                <h5 class="card-title mb-1">Assignments by status</h5>
                                <small class="text-muted">Your current task distribution</small>
                            </div>
                            <span class="dashboard-heading-icon purple">
                                <i class="bi bi-pie-chart"></i>
                            </span>
                        </div>

                        <div class="chart-box">
                            <canvas id="statusChart"
                                    role="img"
                                    aria-label="Doughnut chart of assignments by status"
                                    data-chart="<?= e(json_encode($statusChart)) ?>"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card dashboard-chart-card h-100">
                    <div class="card-body">
                        <div class="dashboard-card-heading">
                            <div>
                                <h5 class="card-title mb-1">Progress by subject</h5>
                                <small class="text-muted">Compare your work across subjects</small>
                            </div>
                            <span class="dashboard-heading-icon cyan">
                                <i class="bi bi-bar-chart-line"></i>
                            </span>
                        </div>

                        <div class="chart-box">
                            <canvas id="subjectChart"
                                    role="img"
                                    aria-label="Stacked bar chart of assignments per subject"
                                    data-chart="<?= e(json_encode($subjectChart)) ?>"></canvas>
                        </div>
                    </div>
                </div>
            </div>

        </div>

    <?php endif; ?>

    <!-- Deadlines and Study Sessions -->
    <div class="dashboard-section-heading">
        <div>
            <span class="dashboard-eyebrow">YOUR SCHEDULE</span>
            <h4>Stay on track</h4>
        </div>
    </div>

    <div class="row g-4 mb-3">

        <!-- Due Soon -->
        <div class="col-lg-7">
            <div class="card dashboard-list-card h-100">
                <div class="card-body">

                    <div class="dashboard-card-heading">
                        <div>
                            <h5 class="card-title mb-1">Due in the next 7 days</h5>
                            <small class="text-muted">Upcoming assignment deadlines</small>
                        </div>

                        <span class="dashboard-heading-icon amber">
                            <i class="bi bi-calendar2-week"></i>
                        </span>
                    </div>

                    <?php if (empty($dueSoon)): ?>

                        <div class="dashboard-empty-inline">
                            <i class="bi bi-check-circle"></i>
                            <p class="mb-0">Nothing due soon. Nice work!</p>
                        </div>

                    <?php else: ?>

                        <ul class="list-group list-group-flush dashboard-list">
                            <?php foreach ($dueSoon as $item): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">

                                    <div>
                                        <a class="fw-semibold text-decoration-none"
                                           href="<?= BASE_URL ?>/assignments.php?edit=<?= (int)$item['id'] ?>">
                                            <?= e($item['title']) ?>
                                        </a>

                                        <div class="small text-muted">
                                            <i class="bi bi-book me-1"></i><?= e($item['subject_name']) ?>
                                        </div>
                                    </div>

                                    <div class="text-end text-nowrap">
                                        <span class="badge bg-<?= $priorityBadge[$item['priority']] ?>">
                                            <?= e(ucfirst($item['priority'])) ?>
                                        </span>

                                        <div class="small mt-1">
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

        <!-- Upcoming Sessions -->
        <div class="col-lg-5">
            <div class="card dashboard-list-card h-100">
                <div class="card-body">

                    <div class="dashboard-card-heading">
                        <div>
                            <h5 class="card-title mb-1">Upcoming study sessions</h5>
                            <small class="text-muted">Your planned learning time</small>
                        </div>

                        <span class="dashboard-heading-icon mint">
                            <i class="bi bi-clock-history"></i>
                        </span>
                    </div>

                    <?php if (empty($sessions)): ?>

                        <div class="dashboard-empty-inline">
                            <i class="bi bi-calendar-plus"></i>
                            <p class="mb-2">No study sessions planned.</p>

                            <a href="<?= BASE_URL ?>/study-planner.php"
                               class="btn btn-sm btn-outline-primary">
                                Plan a session
                            </a>
                        </div>

                    <?php else: ?>

                        <ul class="list-group list-group-flush dashboard-list">
                            <?php foreach ($sessions as $row): ?>
                                <li class="list-group-item px-0">

                                    <div class="fw-semibold"><?= e($row['title']) ?></div>

                                    <div class="small text-muted mt-1">
                                        <i class="bi bi-book me-1"></i><?= e($row['subject_name']) ?>
                                    </div>

                                    <div class="small text-muted mt-1">
                                        <i class="bi bi-calendar3 me-1"></i>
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

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
