<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/FocusLog.php';
require_once __DIR__ . '/classes/Subject.php';

require_login();

// Minute ke "1h 25m" banano
function focus_minutes(int $m): string
{
    $h = intdiv($m, 60);
    $r = $m % 60;
    if ($h > 0) {
        return $r > 0 ? $h . 'h ' . $r . 'm' : $h . 'h';
    }
    return $r . 'm';
}

$userId = (int)$_SESSION['user_id'];
$today  = date('Y-m-d');

$subjects  = [];
$totals    = [];
$recent    = [];
$loadError = false;

try {
    $subjects = (new Subject())->getAllByUser($userId);
    $log      = new FocusLog();
    $totals   = $log->dailyTotals($userId);
    $recent   = $log->recent($userId, 8);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $loadError = true;
}

$streak   = FocusLog::streaks($totals, $today);
$todayMin = (int)($totals[$today] ?? 0);

// Shesh 7 diner chart
$labels = [];
$values = [];
$week   = 0;
for ($i = 6; $i >= 0; $i--) {
    $d        = date('Y-m-d', strtotime('-' . $i . ' days'));
    $labels[] = date('D', strtotime($d));
    $minutes  = (int)($totals[$d] ?? 0);
    $values[] = $minutes;
    $week    += $minutes;
}
$chart = ['labels' => $labels, 'values' => $values];

$statCards = [
    ['Current streak', $streak['current'] . ' day' . ($streak['current'] === 1 ? '' : 's'), 'bi-fire',     'danger'],
    ['Best streak',    $streak['best'] . ' day' . ($streak['best'] === 1 ? '' : 's'),       'bi-trophy',   'success'],
    ['Today',          focus_minutes($todayMin),                                            'bi-sun',      'info'],
    ['Last 7 days',    focus_minutes($week),                                                'bi-calendar-week', 'pending'],
];

if ($streak['current'] === 0) {
    $streakNote = 'Finish a focus session today to start a streak.';
} elseif (!$streak['today_done']) {
    $streakNote = 'Study today to keep your ' . $streak['current'] . '-day streak alive.';
} else {
    $streakNote = 'Streak safe for today. Come back tomorrow to keep it going.';
}

// Chart.js ar focus.js shudhu ei page e
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.js"></script>'
              . '<script src="' . BASE_URL . '/assets/js/focus.js?v=' . filemtime(__DIR__ . '/assets/js/focus.js') . '"></script>';

$pageTitle = 'Focus';
require_once __DIR__ . '/includes/header.php';
?>

<div class="mb-4">
    <h2 class="mb-0">Focus</h2>
    <p class="text-muted mb-0">Study in focused blocks and build a daily streak.</p>
</div>

<?php if ($loadError): ?>
    <div class="alert alert-warning">Could not load some data. Please try again.</div>
<?php endif; ?>

<div class="row g-4">

    <!-- Timer -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body p-4 text-center" id="focusApp">

                <div class="position-relative mx-auto mb-3" style="width: 220px; height: 220px;">
                    <svg viewBox="0 0 200 200" width="220" height="220" style="transform: rotate(-90deg);" aria-hidden="true">
                        <circle cx="100" cy="100" r="88" fill="none" stroke="rgba(128,128,128,.25)" stroke-width="10"></circle>
                        <circle id="ringProgress" cx="100" cy="100" r="88" fill="none" stroke="#6366f1"
                                stroke-width="10" stroke-linecap="round"
                                stroke-dasharray="552.92" stroke-dashoffset="0"></circle>
                    </svg>
                    <div class="position-absolute top-50 start-50 translate-middle">
                        <div id="timeDisplay" style="font-size: 2.6rem; font-weight: 700; font-variant-numeric: tabular-nums;">25:00</div>
                        <div id="statusText" class="small text-muted">Ready</div>
                    </div>
                </div>

                <div class="btn-group mb-3" role="group" aria-label="Quick durations">
                    <button type="button" class="btn btn-outline-primary btn-sm js-preset" data-minutes="15">15 min</button>
                    <button type="button" class="btn btn-outline-primary btn-sm js-preset" data-minutes="25">25 min</button>
                    <button type="button" class="btn btn-outline-primary btn-sm js-preset" data-minutes="50">50 min</button>
                </div>

                <div class="row g-2 text-start mb-3">
                    <div class="col-5">
                        <label for="focusMinutes" class="form-label small mb-1">Minutes</label>
                        <input type="number" class="form-control" id="focusMinutes" value="25" min="1" max="180">
                    </div>
                    <div class="col-7">
                        <label for="focusSubject" class="form-label small mb-1">Subject (optional)</label>
                        <select class="form-select" id="focusSubject">
                            <option value="0">No subject</option>
                            <?php foreach ($subjects as $s): ?>
                                <option value="<?= (int)$s['id'] ?>"><?= e($s['subject_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="d-grid gap-2">
                    <button type="button" id="startBtn" class="btn btn-primary btn-lg">
                        <i class="bi bi-play-fill me-1"></i>Start focus
                    </button>
                    <button type="button" id="stopBtn" class="btn btn-outline-danger d-none">
                        <i class="bi bi-stop-fill me-1"></i>Stop (nothing is saved)
                    </button>
                </div>

                <div id="focusMessage" class="small mt-3" role="status"></div>
            </div>
        </div>
    </div>

    <!-- Stats and chart -->
    <div class="col-lg-7">
        <div class="row g-3 mb-3">
            <?php foreach ($statCards as [$label, $value, $icon, $tone]): ?>
                <div class="col-6">
                    <div class="card h-100">
                        <div class="card-body d-flex align-items-center gap-3">
                            <div class="stat-icon <?= e($tone) ?>"><i class="bi <?= e($icon) ?>"></i></div>
                            <div>
                                <div class="text-muted small"><?= e($label) ?></div>
                                <div class="fs-4 fw-bold"><?= e($value) ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-2">
                    <h5 class="card-title mb-0">Focus minutes, last 7 days</h5>
                    <small class="text-muted"><?= e($streakNote) ?></small>
                </div>
                <div class="chart-box" style="height: 220px;">
                    <canvas id="focusChart" role="img" aria-label="Bar chart of focus minutes per day"
                            data-chart="<?= e(json_encode($chart)) ?>"></canvas>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- Recent sessions -->
<div class="card mt-4">
    <div class="card-body">
        <h5 class="card-title">Recent sessions</h5>

        <?php if (empty($recent)): ?>
            <p class="text-muted mb-0">No focus sessions yet. Start your first one!</p>
        <?php else: ?>
            <ul class="list-group list-group-flush">
                <?php foreach ($recent as $row): ?>
                    <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                        <div>
                            <span class="fw-semibold"><?= e($row['subject_name'] ?? 'No subject') ?></span>
                            <div class="small text-muted"><?= e(date('d M Y, g:i A', strtotime($row['completed_at']))) ?></div>
                        </div>
                        <span class="badge bg-primary"><?= e(focus_minutes((int)$row['minutes'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>