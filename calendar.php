<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/CalendarData.php';

require_login();

// ---------- Chhoto shahajjokari function (shudhu ei page e) ----------

// Assignment er chip er rong (Bootstrap er "subtle" rong: dark/light dui mode e-i thik thake)
function cal_chip_class(array $a): string
{
    if ($a['status'] === 'completed') {
        return 'bg-success-subtle text-success-emphasis cal-done';
    }
    if ($a['overdue']) {
        return 'bg-danger text-white';
    }
    return match ($a['priority']) {
        'high'   => 'bg-danger-subtle text-danger-emphasis',
        'medium' => 'bg-warning-subtle text-warning-emphasis',
        default  => 'bg-secondary-subtle text-secondary-emphasis',
    };
}

// Mobile e chhoto bindu er rong
function cal_dot_class(array $a): string
{
    if ($a['status'] === 'completed') {
        return 'bg-success';
    }
    if ($a['overdue'] || $a['priority'] === 'high') {
        return 'bg-danger';
    }
    return $a['priority'] === 'medium' ? 'bg-warning' : 'bg-secondary';
}

// 150 minute -> "2h 30m"
function cal_minutes(int $m): string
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

// ---------- Kon mash? (?month=2026-12) ----------
$monthParam = (string)($_GET['month'] ?? date('Y-m'));
$valid = false;

if (preg_match('/^(\d{4})-(\d{2})$/', $monthParam, $m)) {
    $year  = (int)$m[1];
    $month = (int)$m[2];
    $valid = checkdate($month, 1, $year) && $year >= 2000 && $year <= 2100;
}
if (!$valid) {
    $monthParam = date('Y-m');   // bhul ba ojana thikana hole ei mash
}

$first    = new DateTimeImmutable($monthParam . '-01');
$last     = $first->modify('last day of this month');
$monthKey = $first->format('Y-m');

// Grid shuru Somobar theke, sesh Robibar e (age ar pore-r mash er din soho)
$gridStart = $first->modify('-' . ((int)$first->format('N') - 1) . ' days');
$gridEnd   = $last->modify('+' . (7 - (int)$last->format('N')) . ' days');

$prevMonth = $first->modify('-1 month')->format('Y-m');
$nextMonth = $first->modify('+1 month')->format('Y-m');

// ---------- Data ane ----------
$assignments = [];
$sessions    = [];
$loadError   = false;

try {
    $data        = new CalendarData();
    $assignments = $data->assignments($userId, $gridStart->format('Y-m-d'), $gridEnd->format('Y-m-d'));
    $sessions    = $data->sessions($userId, $gridStart->format('Y-m-d'), $gridEnd->format('Y-m-d'));
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $loadError = true;
}

// Din onujayi shajano
$byDate  = [];
$summary = ['due' => 0, 'done' => 0, 'overdue' => 0, 'sessions' => 0, 'minutes' => 0];

foreach ($assignments as $a) {
    $overdue = $a['status'] !== 'completed' && $a['due_date'] < $today;

    $byDate[$a['due_date']]['a'][] = [
        'id'       => (int)$a['id'],
        'title'    => $a['title'],
        'subject'  => $a['subject_name'],
        'priority' => $a['priority'],
        'status'   => $a['status'],
        'overdue'  => $overdue,
    ];

    // Sarangsho shudhu ei mash er jonno
    if (substr($a['due_date'], 0, 7) === $monthKey) {
        $summary['due']++;
        if ($a['status'] === 'completed') {
            $summary['done']++;
        }
        if ($overdue) {
            $summary['overdue']++;
        }
    }
}

foreach ($sessions as $s) {
    $minutes = (int)round((strtotime($s['end_time']) - strtotime($s['start_time'])) / 60);

    $byDate[$s['study_date']]['s'][] = [
        'id'      => (int)$s['id'],
        'title'   => $s['title'],
        'subject' => $s['subject_name'],
        'start'   => date('g:i A', strtotime($s['start_time'])),
        'end'     => date('g:i A', strtotime($s['end_time'])),
    ];

    if (substr($s['study_date'], 0, 7) === $monthKey) {
        $summary['sessions']++;
        $summary['minutes'] += max(0, $minutes);
    }
}

// Prottek ghor (cell) er tothyo
$cells  = [];
$cursor = $gridStart;
while ($cursor <= $gridEnd) {
    $date = $cursor->format('Y-m-d');
    $as   = $byDate[$date]['a'] ?? [];
    $ss   = $byDate[$date]['s'] ?? [];

    $cells[] = [
        'date'  => $date,
        'day'   => (int)$cursor->format('j'),
        'other' => $cursor->format('Y-m') !== $monthKey,
        'today' => $date === $today,
        'a'     => $as,
        's'     => $ss,
        'label' => $cursor->format('j F Y') . ': ' . count($as) . ' assignment(s), ' . count($ss) . ' study session(s)',
    ];
    $cursor = $cursor->modify('+1 day');
}

// Din-er bistarito tothyo JavaScript er jonno (shudhu jeigulo te kichu ache)
$panel = [];
foreach ($byDate as $date => $items) {
    $panel[$date] = ['a' => $items['a'] ?? [], 's' => $items['s'] ?? []];
}

$extraScripts = '<script src="' . BASE_URL . '/assets/js/calendar.js?v='
              . filemtime(__DIR__ . '/assets/js/calendar.js') . '"></script>';

$pageTitle = 'Calendar';
require_once __DIR__ . '/includes/header.php';
?>

<style>
    .cal-grid {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
        gap: 1px;
        background: var(--border, var(--bs-border-color));
        border: 1px solid var(--border, var(--bs-border-color));
        border-radius: 14px;
        overflow: hidden;
    }

    .cal-head {
        background: var(--bs-secondary-bg);
        color: var(--bs-secondary-color);
        text-align: center;
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        font-weight: 600;
        padding: 0.55rem 0;
    }

    .cal-cell {
        background: var(--surface-solid, var(--bs-body-bg));
        color: var(--bs-body-color);
        border: 0;
        text-align: left;
        padding: 0.4rem;
        min-height: 112px;
        display: flex;
        flex-direction: column;
        gap: 4px;
        cursor: pointer;
        min-width: 0;
    }

    .cal-cell:hover {
        background: var(--bs-tertiary-bg);
    }

    .cal-cell.is-other {
        opacity: 0.45;
    }

    .cal-cell.is-selected {
        outline: 2px solid #6366f1;
        outline-offset: -2px;
    }

    .cal-num {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.8rem;
        font-weight: 600;
    }

    .cal-cell.is-today .cal-num {
        background: #6366f1;
        color: #fff;
    }

    .cal-chip {
        display: block;
        width: 100%;
        font-size: 0.72rem;
        line-height: 1.3;
        padding: 2px 6px;
        border-radius: 6px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .cal-done {
        text-decoration: line-through;
        opacity: 0.8;
    }

    .cal-more {
        font-size: 0.7rem;
        color: var(--bs-secondary-color);
        padding-left: 4px;
    }

    .cal-dots {
        display: flex;
        flex-wrap: wrap;
        gap: 3px;
        justify-content: center;
    }

    .cal-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        display: inline-block;
    }

    .cal-legend-dot {
        width: 10px;
        height: 10px;
        border-radius: 3px;
        display: inline-block;
    }

    @media (max-width: 767.98px) {
        .cal-cell {
            min-height: 60px;
            padding: 0.25rem;
            align-items: center;
        }
    }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h2 class="mb-0">Calendar</h2>
        <p class="text-muted mb-0">Deadlines and study sessions in one view.</p>
    </div>

    <div class="d-flex align-items-center gap-2">
        <a href="<?= BASE_URL ?>/calendar.php?month=<?= e($prevMonth) ?>" class="btn btn-outline-primary"
           aria-label="Previous month"><i class="bi bi-chevron-left"></i></a>
        <a href="<?= BASE_URL ?>/calendar.php" class="btn btn-outline-primary">Today</a>
        <a href="<?= BASE_URL ?>/calendar.php?month=<?= e($nextMonth) ?>" class="btn btn-outline-primary"
           aria-label="Next month"><i class="bi bi-chevron-right"></i></a>
    </div>
</div>

<?php if ($loadError): ?>
    <div class="alert alert-warning">Could not load your calendar data. Please try again.</div>
<?php endif; ?>

<div class="card">
    <div class="card-body p-3 p-md-4">

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h4 class="mb-0"><?= e($first->format('F Y')) ?></h4>
            <div class="d-flex flex-wrap gap-2">
                <span class="badge bg-primary"><?= (int)$summary['due'] ?> due</span>
                <span class="badge bg-success"><?= (int)$summary['done'] ?> completed</span>
                <span class="badge bg-danger"><?= (int)$summary['overdue'] ?> overdue</span>
                <span class="badge bg-info text-dark">
                    <?= (int)$summary['sessions'] ?> sessions, <?= e(cal_minutes($summary['minutes'])) ?>
                </span>
            </div>
        </div>

        <!-- Calendar -->
        <div class="cal-grid" id="calGrid" data-days="<?= e(json_encode($panel, JSON_UNESCAPED_UNICODE)) ?>">

            <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dayName): ?>
                <div class="cal-head"><?= e($dayName) ?></div>
            <?php endforeach; ?>

            <?php foreach ($cells as $c): ?>
                <?php
                // Boro pordae chip: prothome assignment, tarpor session (sorbocho 3 ta)
                $chips = [];
                foreach ($c['a'] as $a) {
                    $chips[] = ['class' => cal_chip_class($a), 'text' => $a['title'], 'icon' => ''];
                }
                foreach ($c['s'] as $s) {
                    $chips[] = [
                        'class' => 'bg-primary-subtle text-primary-emphasis',
                        'text'  => $s['start'] . ' ' . $s['title'],
                        'icon'  => 'bi-clock',
                    ];
                }
                $shown  = array_slice($chips, 0, 3);
                $hidden = count($chips) - count($shown);

                // Chhoto pordae bindu (sorbocho 6 ta)
                $dots = [];
                foreach ($c['a'] as $a) {
                    $dots[] = cal_dot_class($a);
                }
                foreach ($c['s'] as $s) {
                    $dots[] = 'bg-primary';
                }
                $dots = array_slice($dots, 0, 6);

                $classes = trim(
                    ($c['other'] ? 'is-other ' : '') . ($c['today'] ? 'is-today' : '')
                );
                ?>
                <button type="button" class="cal-cell <?= e($classes) ?>"
                        data-date="<?= e($c['date']) ?>" aria-label="<?= e($c['label']) ?>">
                    <span class="cal-num"><?= (int)$c['day'] ?></span>

                    <span class="d-none d-md-flex flex-column gap-1 w-100">
                        <?php foreach ($shown as $chip): ?>
                            <span class="cal-chip <?= e($chip['class']) ?>">
                                <?php if ($chip['icon'] !== ''): ?><i class="bi <?= e($chip['icon']) ?> me-1"></i><?php endif; ?>
                                <?= e($chip['text']) ?>
                            </span>
                        <?php endforeach; ?>
                        <?php if ($hidden > 0): ?>
                            <span class="cal-more">+<?= (int)$hidden ?> more</span>
                        <?php endif; ?>
                    </span>

                    <?php if (!empty($dots)): ?>
                        <span class="cal-dots d-md-none">
                            <?php foreach ($dots as $dotClass): ?>
                                <span class="cal-dot <?= e($dotClass) ?>"></span>
                            <?php endforeach; ?>
                        </span>
                    <?php endif; ?>
                </button>
            <?php endforeach; ?>
        </div>

        <!-- Legend -->
        <div class="d-flex flex-wrap gap-3 mt-3 small text-muted">
            <span><span class="cal-legend-dot bg-danger-subtle border border-danger-subtle"></span> High</span>
            <span><span class="cal-legend-dot bg-warning-subtle border border-warning-subtle"></span> Medium</span>
            <span><span class="cal-legend-dot bg-secondary-subtle border border-secondary-subtle"></span> Low</span>
            <span><span class="cal-legend-dot bg-danger"></span> Overdue</span>
            <span><span class="cal-legend-dot bg-success-subtle border border-success-subtle"></span> Completed</span>
            <span><span class="cal-legend-dot bg-primary-subtle border border-primary-subtle"></span> Study session</span>
        </div>
    </div>
</div>

<!-- Selected day -->
<div class="card mt-4">
    <div class="card-body p-4">
        <h5 class="card-title" id="dayTitle">Select a day</h5>
        <div id="dayBody" class="text-muted">Click a day to see its assignments and study sessions.</div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>