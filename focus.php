
<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/FocusLog.php';
require_once __DIR__ . '/classes/Subject.php';

require_login();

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

    $log    = new FocusLog();
    $totals = $log->dailyTotals($userId);
    $recent = $log->recent($userId, 8);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $loadError = true;
}

$streak   = FocusLog::streaks($totals, $today);
$todayMin = (int)($totals[$today] ?? 0);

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

$chart = [
    'labels' => $labels,
    'values' => $values
];

$statCards = [
    [
        'Current streak',
        $streak['current'] . ' day' . ($streak['current'] === 1 ? '' : 's'),
        'bi-fire',
        'danger'
    ],
    [
        'Best streak',
        $streak['best'] . ' day' . ($streak['best'] === 1 ? '' : 's'),
        'bi-trophy',
        'success'
    ],
    [
        "Today's focus",
        focus_minutes($todayMin),
        'bi-stopwatch',
        'info'
    ],
    [
        'Last 7 days',
        focus_minutes($week),
        'bi-calendar-week',
        'pending'
    ],
];

if ($streak['current'] === 0) {
    $streakNote = 'Complete a focus session today to start your streak.';
} elseif (!$streak['today_done']) {
    $streakNote = 'Study today to keep your ' . $streak['current'] . '-day streak alive.';
} else {
    $streakNote = 'Your streak is safe for today. Keep it going tomorrow!';
}

$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.js"></script>'
              . '<script src="' . BASE_URL . '/assets/js/focus.js?v='
              . filemtime(__DIR__ . '/assets/js/focus.js') . '"></script>';

$pageTitle = 'Focus';
$pageCss   = 'focus.css';

require_once __DIR__ . '/includes/header.php';
?>

<div class="focus-page">

    <!-- Hero -->
    <section class="focus-hero">
        <div class="focus-hero-content">
            <span class="focus-eyebrow">
                <i class="bi bi-stars"></i>
                YOUR PERSONAL STUDY SPACE
            </span>

            <h1>
                Find your focus.
                <span>Make it count.</span>
            </h1>

            <p>
                One focused session at a time. Build consistency,
                beat distractions and make every minute meaningful.
            </p>

            <div class="focus-hero-note">
                <i class="bi bi-lightning-charge-fill"></i>
                <span>Small progress every day leads to big results.</span>
            </div>
        </div>

        <div class="focus-hero-art" aria-hidden="true">
            <div class="focus-orbit orbit-one"></div>
            <div class="focus-orbit orbit-two"></div>

            <div class="focus-hero-icon">
                <i class="bi bi-hourglass-split"></i>
            </div>

            <span class="focus-art-star star-one">✦</span>
            <span class="focus-art-star star-two">✧</span>
            <span class="focus-art-star star-three">✦</span>
        </div>
    </section>

    <?php if ($loadError): ?>
        <div class="alert alert-warning mt-3">
            Could not load some data. Please try again.
        </div>
    <?php endif; ?>

    <!-- Section heading -->
    <div class="focus-section-heading">
        <div>
            <span class="focus-section-kicker">STAY PRESENT</span>
            <h2>Your focus session</h2>
            <p>Choose your duration, pick a subject and get started.</p>
        </div>

        <span class="focus-live-label">
            <span></span>
            FOCUS MODE
        </span>
    </div>

    <!-- Timer and insights -->
    <div class="focus-workspace">

        <section class="focus-timer-card" id="focusApp">

            <div class="timer-card-top">
                <div>
                    <span class="timer-kicker">TIME TO CONCENTRATE</span>
                    <h3>Deep work session</h3>
                </div>

                <div class="timer-top-icon">
                    <i class="bi bi-bullseye"></i>
                </div>
            </div>

            <!-- Timer ring -->
            <div class="timer-visual">
                <svg viewBox="0 0 200 200" class="timer-ring" aria-hidden="true">
                    <defs>
                        <linearGradient id="focusGradient" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#7865f5"/>
                            <stop offset="100%" stop-color="#55d9e8"/>
                        </linearGradient>
                    </defs>

                    <circle
                        cx="100"
                        cy="100"
                        r="88"
                        class="ring-track">
                    </circle>

                    <circle
                        id="ringProgress"
                        cx="100"
                        cy="100"
                        r="88"
                        class="ring-progress"
                        stroke-dasharray="552.92"
                        stroke-dashoffset="0">
                    </circle>
                </svg>

                <div class="timer-center">
                    <div id="timeDisplay">25:00</div>
                    <div id="statusText">Ready when you are</div>
                </div>
            </div>

            <!-- Presets -->
            <div class="timer-presets">
                <span class="timer-label">QUICK SELECT</span>

                <div class="preset-buttons">
                    <button type="button" class="js-preset" data-minutes="15">
                        15 min
                    </button>

                    <button type="button" class="js-preset active" data-minutes="25">
                        25 min
                    </button>

                    <button type="button" class="js-preset" data-minutes="50">
                        50 min
                    </button>
                </div>
            </div>

            <!-- Settings -->
            <div class="timer-settings">
                <div>
                    <label for="focusMinutes">Duration (minutes)</label>

                    <input
                        type="number"
                        class="form-control"
                        id="focusMinutes"
                        value="25"
                        min="1"
                        max="180">
                </div>

                <div>
                    <label for="focusSubject">Choose subject</label>

                    <select class="form-select" id="focusSubject">
                        <option value="0">No subject</option>

                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= (int)$s['id'] ?>">
                                <?= e($s['subject_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Actions -->
            <div class="timer-actions">
                <button type="button" id="startBtn" class="btn btn-primary">
                    <i class="bi bi-play-fill"></i>
                    Start focus
                </button>

                <button type="button" id="stopBtn" class="btn btn-outline-danger d-none">
                    <i class="bi bi-stop-fill"></i>
                    Stop session
                </button>
            </div>

            <div id="focusMessage" class="focus-message" role="status"></div>

            <div class="timer-footer-note">
                <i class="bi bi-shield-check"></i>
                Your completed sessions are tracked automatically.
            </div>

        </section>

        <!-- Insights -->
        <div class="focus-insights">

            <div class="focus-stats-grid">
                <?php foreach ($statCards as [$label, $value, $icon, $tone]): ?>
                    <div class="focus-stat-card">
                        <div class="focus-stat-icon <?= e($tone) ?>">
                            <i class="bi <?= e($icon) ?>"></i>
                        </div>

                        <div class="focus-stat-info">
                            <span><?= e($label) ?></span>
                            <strong><?= e($value) ?></strong>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Weekly chart -->
            <section class="focus-chart-card">
                <div class="focus-card-heading">
                    <div>
                        <span class="focus-section-kicker">YOUR CONSISTENCY</span>
                        <h3>Weekly focus activity</h3>
                    </div>

                    <span class="chart-icon">
                        <i class="bi bi-graph-up-arrow"></i>
                    </span>
                </div>

                <p class="focus-chart-subtitle">
                    Your study minutes over the last seven days.
                </p>

                <div class="focus-chart-wrap">
                    <canvas
                        id="focusChart"
                        role="img"
                        aria-label="Bar chart of focus minutes per day"
                        data-chart="<?= e(json_encode($chart)) ?>">
                    </canvas>
                </div>

                <div class="focus-streak-note">
                    <i class="bi bi-fire"></i>
                    <span><?= e($streakNote) ?></span>
                </div>
            </section>

        </div>
    </div>

    <!-- Recent sessions -->
    <section class="focus-recent-card">

        <div class="focus-card-heading">
            <div>
                <span class="focus-section-kicker">YOUR JOURNEY</span>
                <h3>Recent focus sessions</h3>
                <p>Every completed session is a step forward.</p>
            </div>

            <div class="recent-heading-icon">
                <i class="bi bi-clock-history"></i>
            </div>
        </div>

        <?php if (empty($recent)): ?>

            <div class="focus-empty-state">
                <div>
                    <i class="bi bi-hourglass"></i>
                </div>

                <h4>Your journey starts here</h4>

                <p>
                    No focus sessions yet. Complete your first session
                    and it will appear here.
                </p>
            </div>

        <?php else: ?>

            <div class="focus-session-list">
                <?php foreach ($recent as $row): ?>
                    <div class="focus-session-item">

                        <div class="session-subject-icon">
                            <i class="bi bi-book"></i>
                        </div>

                        <div class="session-details">
                            <strong>
                                <?= e($row['subject_name'] ?? 'No subject') ?>
                            </strong>

                            <span>
                                <?= e(date('d M Y, g:i A', strtotime($row['completed_at']))) ?>
                            </span>
                        </div>

                        <div class="session-duration">
                            <i class="bi bi-clock"></i>
                            <?= e(focus_minutes((int)$row['minutes'])) ?>
                        </div>

                    </div>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>

    </section>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
