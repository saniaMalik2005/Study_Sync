
<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/CalendarData.php';

require_login();

function cal_chip_class(array $a): string
{
    if ($a['status'] === 'completed') return 'bg-success-subtle text-success-emphasis cal-done';
    if ($a['overdue']) return 'bg-danger text-white';

    return match ($a['priority']) {
        'high' => 'bg-danger-subtle text-danger-emphasis',
        'medium' => 'bg-warning-subtle text-warning-emphasis',
        default => 'bg-secondary-subtle text-secondary-emphasis',
    };
}

function cal_dot_class(array $a): string
{
    if ($a['status'] === 'completed') return 'bg-success';
    if ($a['overdue'] || $a['priority'] === 'high') return 'bg-danger';
    return $a['priority'] === 'medium' ? 'bg-warning' : 'bg-secondary';
}

function cal_minutes(int $m): string
{
    $h = intdiv($m, 60);
    $r = $m % 60;

    if ($h > 0) return $r > 0 ? $h . 'h ' . $r . 'm' : $h . 'h';
    return $r . 'm';
}

$userId = (int)$_SESSION['user_id'];
$today = date('Y-m-d');

$monthParam = (string)($_GET['month'] ?? date('Y-m'));
$valid = false;

if (preg_match('/^(\d{4})-(\d{2})$/', $monthParam, $m)) {
    $year = (int)$m[1];
    $month = (int)$m[2];
    $valid = checkdate($month, 1, $year) && $year >= 2000 && $year <= 2100;
}

if (!$valid) $monthParam = date('Y-m');

$first = new DateTimeImmutable($monthParam . '-01');
$last = $first->modify('last day of this month');
$monthKey = $first->format('Y-m');

$gridStart = $first->modify('-' . ((int)$first->format('N') - 1) . ' days');
$gridEnd = $last->modify('+' . (7 - (int)$last->format('N')) . ' days');

$prevMonth = $first->modify('-1 month')->format('Y-m');
$nextMonth = $first->modify('+1 month')->format('Y-m');

$assignments = [];
$sessions = [];
$loadError = false;

try {
    $data = new CalendarData();
    $assignments = $data->assignments($userId, $gridStart->format('Y-m-d'), $gridEnd->format('Y-m-d'));
    $sessions = $data->sessions($userId, $gridStart->format('Y-m-d'), $gridEnd->format('Y-m-d'));
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $loadError = true;
}

$byDate = [];
$summary = ['due' => 0, 'done' => 0, 'overdue' => 0, 'sessions' => 0, 'minutes' => 0];

foreach ($assignments as $a) {
    $overdue = $a['status'] !== 'completed' && $a['due_date'] < $today;

    $byDate[$a['due_date']]['a'][] = [
        'id' => (int)$a['id'],
        'title' => $a['title'],
        'subject' => $a['subject_name'],
        'priority' => $a['priority'],
        'status' => $a['status'],
        'overdue' => $overdue,
    ];

    if (substr($a['due_date'], 0, 7) === $monthKey) {
        $summary['due']++;
        if ($a['status'] === 'completed') $summary['done']++;
        if ($overdue) $summary['overdue']++;
    }
}

foreach ($sessions as $s) {
    $minutes = (int)round((strtotime($s['end_time']) - strtotime($s['start_time'])) / 60);

    $byDate[$s['study_date']]['s'][] = [
        'id' => (int)$s['id'],
        'title' => $s['title'],
        'subject' => $s['subject_name'],
        'start' => date('g:i A', strtotime($s['start_time'])),
        'end' => date('g:i A', strtotime($s['end_time'])),
    ];

    if (substr($s['study_date'], 0, 7) === $monthKey) {
        $summary['sessions']++;
        $summary['minutes'] += max(0, $minutes);
    }
}

$cells = [];
$cursor = $gridStart;

while ($cursor <= $gridEnd) {
    $date = $cursor->format('Y-m-d');
    $as = $byDate[$date]['a'] ?? [];
    $ss = $byDate[$date]['s'] ?? [];

    $cells[] = [
        'date' => $date,
        'day' => (int)$cursor->format('j'),
        'other' => $cursor->format('Y-m') !== $monthKey,
        'today' => $date === $today,
        'a' => $as,
        's' => $ss,
        'label' => $cursor->format('j F Y') . ': ' . count($as) . ' assignment(s), ' . count($ss) . ' study session(s)',
    ];

    $cursor = $cursor->modify('+1 day');
}

$panel = [];
foreach ($byDate as $date => $items) {
    $panel[$date] = ['a' => $items['a'] ?? [], 's' => $items['s'] ?? []];
}

$pageTitle = 'Calendar';
$pageCss = 'calendar.css';

$extraScripts = '<script src="' . BASE_URL . '/assets/js/calendar.js?v='
              . filemtime(__DIR__ . '/assets/js/calendar.js') . '"></script>';

require_once __DIR__ . '/includes/header.php';
?>

<div class="calendar-page">

    <section class="calendar-hero">
        <div class="calendar-hero-content">
            <div class="calendar-eyebrow">
                <i class="bi bi-calendar3"></i>
                YOUR STUDY SCHEDULE
            </div>
            <h1>Plan your days.<br><span>Own your progress.</span></h1>
            <p>Keep track of deadlines, study sessions, and everything that moves you forward.</p>
        </div>

        <div class="calendar-hero-icon">
            <i class="bi bi-calendar2-week"></i>
            <span class="calendar-icon-spark spark-one"></span>
            <span class="calendar-icon-spark spark-two"></span>
        </div>
    </section>

    <?php if ($loadError): ?>
        <div class="alert alert-warning mt-3">
            Could not load your calendar data. Please try again.
        </div>
    <?php endif; ?>

    <section class="calendar-stats">
        <div class="calendar-stat">
            <div class="calendar-stat-icon stat-purple"><i class="bi bi-journal-text"></i></div>
            <div><span>Due this month</span><strong><?= (int)$summary['due'] ?></strong></div>
        </div>
        <div class="calendar-stat">
            <div class="calendar-stat-icon stat-green"><i class="bi bi-check2-circle"></i></div>
            <div><span>Completed</span><strong><?= (int)$summary['done'] ?></strong></div>
        </div>
        <div class="calendar-stat">
            <div class="calendar-stat-icon stat-red"><i class="bi bi-exclamation-circle"></i></div>
            <div><span>Overdue</span><strong><?= (int)$summary['overdue'] ?></strong></div>
        </div>
        <div class="calendar-stat">
            <div class="calendar-stat-icon stat-cyan"><i class="bi bi-clock-history"></i></div>
            <div><span>Study time</span><strong><?= e(cal_minutes($summary['minutes'])) ?></strong><small><?= (int)$summary['sessions'] ?> sessions</small></div>
        </div>
    </section>

    <section class="calendar-main-card">
        <div class="calendar-toolbar">
            <div>
                <span class="calendar-section-label">YOUR SCHEDULE</span>
                <h2><?= e($first->format('F Y')) ?></h2>
                <p>Choose a date to explore your plans.</p>
            </div>

            <div class="calendar-navigation">
                <a href="<?= BASE_URL ?>/calendar.php?month=<?= e($prevMonth) ?>" aria-label="Previous month">
                    <i class="bi bi-chevron-left"></i>
                </a>
                <a class="calendar-today-btn" href="<?= BASE_URL ?>/calendar.php">Today</a>
                <a href="<?= BASE_URL ?>/calendar.php?month=<?= e($nextMonth) ?>" aria-label="Next month">
                    <i class="bi bi-chevron-right"></i>
                </a>
            </div>
        </div>

        <div class="calendar-grid" id="calGrid"
             data-days="<?= e(json_encode($panel, JSON_UNESCAPED_UNICODE)) ?>">

            <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dayName): ?>
                <div class="calendar-weekday"><?= e($dayName) ?></div>
            <?php endforeach; ?>

            <?php foreach ($cells as $c): ?>
                <?php
                $chips = [];

                foreach ($c['a'] as $a) {
                    $chips[] = ['class' => cal_chip_class($a), 'text' => $a['title'], 'icon' => ''];
                }

                foreach ($c['s'] as $s) {
                    $chips[] = [
                        'class' => 'bg-primary-subtle text-primary-emphasis',
                        'text' => $s['start'] . ' ' . $s['title'],
                        'icon' => 'bi-clock'
                    ];
                }

                $shown = array_slice($chips, 0, 3);
                $hidden = count($chips) - count($shown);

                $dots = [];
                foreach ($c['a'] as $a) $dots[] = cal_dot_class($a);
                foreach ($c['s'] as $s) $dots[] = 'bg-primary';
                $dots = array_slice($dots, 0, 6);

                $classes = trim(($c['other'] ? 'is-other ' : '') . ($c['today'] ? 'is-today' : ''));
                ?>

                <button type="button" class="calendar-day <?= e($classes) ?>"
                        data-date="<?= e($c['date']) ?>"
                        aria-label="<?= e($c['label']) ?>">

                    <span class="calendar-day-number"><?= (int)$c['day'] ?></span>

                    <span class="calendar-day-events d-none d-md-flex">
                        <?php foreach ($shown as $chip): ?>
                            <span class="calendar-event <?= e($chip['class']) ?>">
                                <?php if ($chip['icon'] !== ''): ?>
                                    <i class="bi <?= e($chip['icon']) ?> me-1"></i>
                                <?php endif; ?>
                                <?= e($chip['text']) ?>
                            </span>
                        <?php endforeach; ?>

                        <?php if ($hidden > 0): ?>
                            <span class="calendar-more">+<?= (int)$hidden ?> more</span>
                        <?php endif; ?>
                    </span>

                    <?php if (!empty($dots)): ?>
                        <span class="calendar-dots d-md-none">
                            <?php foreach ($dots as $dotClass): ?>
                                <span class="calendar-dot <?= e($dotClass) ?>"></span>
                            <?php endforeach; ?>
                        </span>
                    <?php endif; ?>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="calendar-legend">
            <span><i class="legend-dot legend-high"></i> High priority</span>
            <span><i class="legend-dot legend-medium"></i> Medium</span>
            <span><i class="legend-dot legend-low"></i> Low</span>
            <span><i class="legend-dot legend-overdue"></i> Overdue</span>
            <span><i class="legend-dot legend-completed"></i> Completed</span>
            <span><i class="legend-dot legend-session"></i> Study session</span>
        </div>
    </section>

    <section class="calendar-day-panel">
        <div class="day-panel-heading">
            <div class="day-panel-icon"><i class="bi bi-calendar-check"></i></div>
            <div>
                <span class="calendar-section-label">DAILY OVERVIEW</span>
                <h3 id="dayTitle">Select a day</h3>
            </div>
        </div>
        <div id="dayBody" class="calendar-day-body">
            <div class="calendar-empty">
                <i class="bi bi-calendar2-plus"></i>
                <p>Click a day to see its assignments and study sessions.</p>
            </div>
        </div>
    </section>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
