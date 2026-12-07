<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/Routine.php';

require_login();

// Shorbomot shotorko na kore, utsahito kore
function routine_verdict(int $percent): string
{
    if ($percent >= 100) {
        return 'Perfect day! Everything on your list is done.';
    }
    if ($percent >= 70) {
        return 'Great day. Just a few things left.';
    }
    if ($percent >= 40) {
        return 'A decent start. Pick one thing and finish it.';
    }
    return 'Tough days happen. Tomorrow is a fresh start.';
}

$userId  = (int)$_SESSION['user_id'];
$today   = date('Y-m-d');
$minDate = date('Y-m-d', strtotime('-30 days'));

// ---------- Kon din? (?date=2026-12-08) ----------
$date   = (string)($_GET['date'] ?? $today);
$parsed = DateTime::createFromFormat('Y-m-d', $date);

if (!$parsed || $parsed->format('Y-m-d') !== $date || $date > $today || $date < $minDate) {
    $date = $today;   // bhul, bhobishyot ba onek purono hole ajke-r din
}

$isToday  = $date === $today;
$prevDate = date('Y-m-d', strtotime($date . ' -1 day'));
$nextDate = date('Y-m-d', strtotime($date . ' +1 day'));
$canPrev  = $prevDate >= $minDate;
$canNext  = $nextDate <= $today;
$editable = $date >= date('Y-m-d', strtotime('-7 days'));   // API shudhu 7 din ager porjonto

// ---------- Data ane ----------
$items      = [];
$week       = [];
$totalItems = 0;
$loadError  = false;

try {
    $routine    = new Routine();
    $totalItems = $routine->countItems($userId);
    $items      = $routine->itemsForDate($userId, $date);
    $week       = $routine->weekSummary($userId, $today, 7);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $loadError = true;
}

$planned = count($items);
$done    = 0;
foreach ($items as $it) {
    if ((int)$it['done'] === 1) {
        $done++;
    }
}
$percent   = $planned > 0 ? (int)round($done / $planned * 100) : 0;
$leftLabel = $isToday ? 'Still to do' : 'Missed';

$extraScripts = '<script src="' . BASE_URL . '/assets/js/routine.js?v='
              . filemtime(__DIR__ . '/assets/js/routine.js') . '"></script>';

$pageTitle = 'Routine';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h2 class="mb-0">Daily Routine</h2>
        <p class="text-muted mb-0"><?= e(date('l, d F Y', strtotime($date))) ?><?= $isToday ? ' (today)' : '' ?></p>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        <?php if ($canPrev): ?>
            <a href="<?= BASE_URL ?>/routine.php?date=<?= e($prevDate) ?>" class="btn btn-outline-primary"
               aria-label="Previous day"><i class="bi bi-chevron-left"></i></a>
        <?php else: ?>
            <button class="btn btn-outline-primary" disabled aria-label="Previous day"><i class="bi bi-chevron-left"></i></button>
        <?php endif; ?>

        <a href="<?= BASE_URL ?>/routine.php" class="btn btn-outline-primary">Today</a>

        <?php if ($canNext): ?>
            <a href="<?= BASE_URL ?>/routine.php?date=<?= e($nextDate) ?>" class="btn btn-outline-primary"
               aria-label="Next day"><i class="bi bi-chevron-right"></i></a>
        <?php else: ?>
            <button class="btn btn-outline-primary" disabled aria-label="Next day"><i class="bi bi-chevron-right"></i></button>
        <?php endif; ?>

        <a href="<?= BASE_URL ?>/routine-manage.php" class="btn btn-primary">
            <i class="bi bi-sliders me-1"></i>Edit routine
        </a>
    </div>
</div>

<?php if ($loadError): ?>
    <div class="alert alert-warning">Could not load your routine. Please try again.</div>
<?php endif; ?>

<?php if ($totalItems === 0 && !$loadError): ?>
    <!-- Prothomber khali obostha -->
    <div class="card">
        <div class="card-body text-center py-5">
            <div class="feature-icon mx-auto mb-3"><i class="bi bi-sunrise"></i></div>
            <h5>Plan your day, then see how it went</h5>
            <p class="text-muted mb-3">
                Add the things you want to do every day, from waking up to going to sleep.<br>
                At the end of the day you will see what you did and what you missed.
            </p>
            <form method="POST" action="<?= BASE_URL ?>/routine-manage.php" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="seed">
                <button type="submit" class="btn btn-primary"><i class="bi bi-magic me-1"></i>Use a sample routine</button>
            </form>
            <a href="<?= BASE_URL ?>/routine-manage.php" class="btn btn-outline-primary">Build my own</a>
        </div>
    </div>
<?php elseif (!$loadError): ?>

    <div id="routineApp" data-date="<?= e($date) ?>" data-today="<?= $isToday ? '1' : '0' ?>"
         data-left-label="<?= e($leftLabel) ?>" data-editable="<?= $editable ? '1' : '0' ?>">

        <div class="row g-4">

            <!-- Checklist -->
            <div class="col-lg-7">
                <div class="card h-100">
                    <div class="card-body p-4">
                        <h5 class="card-title mb-3">Checklist</h5>

                        <?php if (empty($items)): ?>
                            <p class="text-muted mb-0">Nothing is scheduled for this day.</p>
                        <?php else: ?>
                            <?php if (!$editable): ?>
                                <div class="alert alert-secondary py-2 small">
                                    This day is more than 7 days ago, so it is read-only.
                                </div>
                            <?php endif; ?>

                            <ul class="list-group list-group-flush" id="routineList">
                                <?php foreach ($items as $it): ?>
                                    <li class="list-group-item px-0 d-flex align-items-center gap-3">
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input js-routine-toggle" type="checkbox" role="switch"
                                                   id="r<?= (int)$it['id'] ?>"
                                                   data-id="<?= (int)$it['id'] ?>"
                                                   data-title="<?= e($it['title']) ?>"
                                                   data-time="<?= e(date('g:i A', strtotime($it['time_of_day']))) ?>"
                                                   <?= (int)$it['done'] === 1 ? 'checked' : '' ?>
                                                   <?= $editable ? '' : 'disabled' ?>>
                                        </div>
                                        <label class="flex-grow-1 m-0" for="r<?= (int)$it['id'] ?>">
                                            <span class="fw-semibold"><?= e($it['title']) ?></span>
                                            <span class="d-block small text-muted">
                                                <?= e(date('g:i A', strtotime($it['time_of_day']))) ?>
                                            </span>
                                        </label>
                                        <span class="spinner-border spinner-border-sm text-primary d-none js-routine-spinner" role="status"></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>

                            <div id="routineMessage" class="small mt-3" role="status"></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Day summary -->
            <div class="col-lg-5">
                <div class="card h-100">
                    <div class="card-body p-4">
                        <h5 class="card-title mb-3"><?= $isToday ? 'Today so far' : 'Day review' ?></h5>

                        <?php if (empty($items)): ?>
                            <p class="text-muted mb-0">No summary, because nothing was planned.</p>
                        <?php else: ?>
                            <div class="d-flex align-items-end justify-content-between mb-2">
                                <div>
                                    <span class="display-6 fw-bold" id="percentText"><?= (int)$percent ?>%</span>
                                </div>
                                <div class="text-muted small text-end">
                                    <span id="doneCount"><?= (int)$done ?></span> of
                                    <span id="totalCount"><?= (int)$planned ?></span> done
                                </div>
                            </div>

                            <div class="progress mb-3" role="progressbar" aria-label="Routine completion"
                                 aria-valuenow="<?= (int)$percent ?>" aria-valuemin="0" aria-valuemax="100"
                                 style="height: 14px;" id="routineProgress">
                                <div class="progress-bar bg-success" id="routineBar" style="width: <?= (int)$percent ?>%;"></div>
                            </div>

                            <p class="fw-semibold mb-3" id="routineVerdict"><?= e(routine_verdict($percent)) ?></p>

                            <h6 class="text-uppercase small text-muted mb-2"><?= e($leftLabel) ?></h6>
                            <ul class="list-unstyled mb-0" id="leftList">
                                <?php foreach ($items as $it): ?>
                                    <?php if ((int)$it['done'] !== 1): ?>
                                        <li class="d-flex justify-content-between gap-2 py-1">
                                            <span><i class="bi bi-circle me-2 text-muted"></i><?= e($it['title']) ?></span>
                                            <span class="text-muted small text-nowrap"><?= e(date('g:i A', strtotime($it['time_of_day']))) ?></span>
                                        </li>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </ul>
                            <p class="text-success mb-0 <?= $done === $planned ? '' : 'd-none' ?>" id="leftEmpty">
                                <i class="bi bi-check-circle-fill me-1"></i>Nothing left.
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Last 7 days -->
    <div class="card mt-4">
        <div class="card-body p-4">
            <h5 class="card-title mb-3">Last 7 days</h5>
            <div class="row g-2 text-center">
                <?php foreach ($week as $w): ?>
                    <div class="col">
                        <a href="<?= BASE_URL ?>/routine.php?date=<?= e($w['date']) ?>"
                           class="d-block text-decoration-none rounded p-2 border <?= $w['date'] === $date ? 'border-primary' : '' ?>">
                            <div class="small text-muted"><?= e($w['label']) ?></div>
                            <div class="fw-bold">
                                <?= $w['percent'] === null ? '-' : (int)$w['percent'] . '%' ?>
                            </div>
                            <div class="progress mt-1" style="height: 6px;">
                                <div class="progress-bar bg-success" style="width: <?= (int)($w['percent'] ?? 0) ?>%;"></div>
                            </div>
                            <div class="small text-muted mt-1">
                                <?= $w['planned'] > 0 ? (int)$w['done'] . '/' . (int)$w['planned'] : '' ?>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>