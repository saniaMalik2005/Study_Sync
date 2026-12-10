
<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/Routine.php';

require_login();

function routine_verdict(int $percent): string
{
    if ($percent >= 100) return 'Perfect day! Everything on your list is done.';
    if ($percent >= 70) return 'Great day. Just a few things left.';
    if ($percent >= 40) return 'A decent start. Pick one thing and finish it.';
    return 'Tough days happen. Tomorrow is a fresh start.';
}

$userId  = (int) $_SESSION['user_id'];
$today   = date('Y-m-d');
$minDate = date('Y-m-d', strtotime('-30 days'));

$date   = (string) ($_GET['date'] ?? $today);
$parsed = DateTime::createFromFormat('Y-m-d', $date);

if (!$parsed || $parsed->format('Y-m-d') !== $date || $date > $today || $date < $minDate) {
    $date = $today;
}

$isToday  = $date === $today;
$prevDate = date('Y-m-d', strtotime($date . ' -1 day'));
$nextDate = date('Y-m-d', strtotime($date . ' +1 day'));
$canPrev  = $prevDate >= $minDate;
$canNext  = $nextDate <= $today;
$editable = $date >= date('Y-m-d', strtotime('-7 days'));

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
$done = 0;

foreach ($items as $it) {
    if ((int) $it['done'] === 1) {
        $done++;
    }
}

$percent   = $planned > 0 ? (int) round($done / $planned * 100) : 0;
$leftLabel = $isToday ? 'Still to do' : 'Missed';

$extraScripts = '<script src="' . BASE_URL . '/assets/js/routine.js?v='
              . filemtime(__DIR__ . '/assets/js/routine.js') . '"></script>';

$pageTitle = 'Daily Routine';
$pageCss   = 'routine.css';

require_once __DIR__ . '/includes/header.php';
?>

<div class="routine-page">

    <!-- Hero -->
    <section class="routine-hero">
        <div class="routine-hero-content">
            <div class="routine-eyebrow">
                <i class="bi bi-stars"></i>
                YOUR DAILY RHYTHM
            </div>

            <h1><?= $isToday ? 'Make today <span>count.</span>' : 'Your day, <span>reviewed.</span>' ?></h1>

            <p>
                <?= $isToday
                    ? 'Small steps, consistent effort, and a little progress every day.'
                    : 'Look back at your progress. Every effort matters.' ?>
            </p>

            <div class="routine-date-label">
                <i class="bi bi-calendar3"></i>
                <?= e(date('l, d F Y', strtotime($date))) ?>
                <?php if ($isToday): ?>
                    <span class="routine-today-pill">TODAY</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="routine-hero-art" aria-hidden="true">
            <div class="routine-orbit orbit-one"></div>
            <div class="routine-orbit orbit-two"></div>
            <div class="routine-sun">
                <i class="bi bi-sun-fill"></i>
            </div>
            <div class="routine-spark spark-one">✦</div>
            <div class="routine-spark spark-two">✧</div>
            <div class="routine-spark spark-three">✦</div>
        </div>
    </section>

    <!-- Navigation -->
    <div class="routine-toolbar">
        <div class="routine-toolbar-left">
            <span class="routine-section-kicker">YOUR SCHEDULE</span>
            <h2><?= $isToday ? 'Today’s routine' : 'Daily overview' ?></h2>
        </div>

        <div class="routine-navigation">
            <?php if ($canPrev): ?>
                <a href="<?= BASE_URL ?>/routine.php?date=<?= e($prevDate) ?>"
                   class="routine-nav-btn" aria-label="Previous day">
                    <i class="bi bi-chevron-left"></i>
                </a>
            <?php else: ?>
                <button class="routine-nav-btn" disabled aria-label="Previous day">
                    <i class="bi bi-chevron-left"></i>
                </button>
            <?php endif; ?>

            <a href="<?= BASE_URL ?>/routine.php"
               class="routine-today-btn <?= $isToday ? 'is-current' : '' ?>">
                <i class="bi bi-calendar-check"></i>
                Today
            </a>

            <?php if ($canNext): ?>
                <a href="<?= BASE_URL ?>/routine.php?date=<?= e($nextDate) ?>"
                   class="routine-nav-btn" aria-label="Next day">
                    <i class="bi bi-chevron-right"></i>
                </a>
            <?php else: ?>
                <button class="routine-nav-btn" disabled aria-label="Next day">
                    <i class="bi bi-chevron-right"></i>
                </button>
            <?php endif; ?>

            <a href="<?= BASE_URL ?>/routine-manage.php" class="routine-manage-btn">
                <i class="bi bi-sliders"></i>
                Edit routine
            </a>
        </div>
    </div>

    <?php if ($loadError): ?>
        <div class="routine-error">
            <i class="bi bi-exclamation-circle"></i>
            Could not load your routine. Please try again.
        </div>
    <?php endif; ?>

    <?php if ($totalItems === 0 && !$loadError): ?>

        <!-- Empty state -->
        <section class="routine-empty">
            <div class="routine-empty-icon">
                <i class="bi bi-sunrise"></i>
            </div>
            <span class="routine-section-kicker">A FRESH START</span>
            <h2>Your day starts with a plan.</h2>
            <p>
                Create your daily routine and turn little habits into meaningful progress.
                From your morning start to your bedtime, make every moment count.
            </p>

            <div class="routine-empty-actions">
                <form method="POST" action="<?= BASE_URL ?>/routine-manage.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="seed">
                    <button type="submit" class="routine-manage-btn">
                        <i class="bi bi-magic"></i>
                        Use sample routine
                    </button>
                </form>

                <a href="<?= BASE_URL ?>/routine-manage.php" class="routine-secondary-btn">
                    Build my own <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </section>

    <?php elseif (!$loadError): ?>

        <div id="routineApp"
             data-date="<?= e($date) ?>"
             data-today="<?= $isToday ? '1' : '0' ?>"
             data-left-label="<?= e($leftLabel) ?>"
             data-editable="<?= $editable ? '1' : '0' ?>">

            <!-- Statistics -->
            <section class="routine-stats">
                <article class="routine-stat-card">
                    <div class="routine-stat-icon violet">
                        <i class="bi bi-list-check"></i>
                    </div>
                    <div>
                        <span class="routine-stat-label">PLANNED TASKS</span>
                        <strong><?= (int) $planned ?></strong>
                        <small>Things on your list</small>
                    </div>
                </article>

                <article class="routine-stat-card">
                    <div class="routine-stat-icon cyan">
                        <i class="bi bi-check2-circle"></i>
                    </div>
                    <div>
                        <span class="routine-stat-label">COMPLETED</span>
                        <strong id="doneCount"><?= (int) $done ?></strong>
                        <small>Tasks finished</small>
                    </div>
                </article>

                <article class="routine-stat-card">
                    <div class="routine-stat-icon pink">
                        <i class="bi bi-graph-up-arrow"></i>
                    </div>
                    <div>
                        <span class="routine-stat-label">YOUR PROGRESS</span>
                        <strong id="percentText"><?= (int) $percent ?>%</strong>
                        <small>Keep moving forward</small>
                    </div>
                </article>
            </section>

            <div class="row g-4 routine-main-grid">

                <!-- Checklist -->
                <div class="col-lg-7">
                    <section class="routine-panel routine-checklist-panel">
                        <div class="routine-panel-heading">
                            <div>
                                <span class="routine-section-kicker">ONE STEP AT A TIME</span>
                                <h3>Daily checklist</h3>
                                <p>Check off each task as you complete it.</p>
                            </div>
                            <div class="routine-heading-icon">
                                <i class="bi bi-clipboard2-check"></i>
                            </div>
                        </div>

                        <?php if (!$editable): ?>
                            <div class="routine-readonly">
                                <i class="bi bi-lock"></i>
                                This day is more than 7 days ago, so it is read-only.
                            </div>
                        <?php endif; ?>

                        <?php if (empty($items)): ?>
                            <div class="routine-no-items">
                                <i class="bi bi-calendar2-x"></i>
                                <strong>Nothing planned for this day.</strong>
                                <span>Choose another day or update your routine.</span>
                            </div>
                        <?php else: ?>
                            <ul class="routine-list" id="routineList">
                                <?php foreach ($items as $it): ?>
                                    <li class="routine-task <?= (int) $it['done'] === 1 ? 'is-done' : '' ?>">
                                        <div class="routine-task-check">
                                            <input class="form-check-input js-routine-toggle"
                                                   type="checkbox"
                                                   role="switch"
                                                   id="r<?= (int) $it['id'] ?>"
                                                   data-id="<?= (int) $it['id'] ?>"
                                                   data-title="<?= e($it['title']) ?>"
                                                   data-time="<?= e(date('g:i A', strtotime($it['time_of_day']))) ?>"
                                                   <?= (int) $it['done'] === 1 ? 'checked' : '' ?>
                                                   <?= $editable ? '' : 'disabled' ?>>

                                            <label for="r<?= (int) $it['id'] ?>" class="routine-task-label">
                                                <span class="routine-task-title"><?= e($it['title']) ?></span>
                                                <span class="routine-task-time">
                                                    <i class="bi bi-clock"></i>
                                                    <?= e(date('g:i A', strtotime($it['time_of_day']))) ?>
                                                </span>
                                            </label>
                                        </div>

                                        <div class="routine-task-status">
                                            <span class="routine-done-label">Done</span>
                                            <span class="spinner-border spinner-border-sm text-primary d-none js-routine-spinner"
                                                  role="status"></span>
                                            <i class="bi bi-arrow-up-right"></i>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>

                            <div id="routineMessage" class="routine-message small" role="status"></div>
                        <?php endif; ?>
                    </section>
                </div>

                <!-- Progress summary -->
                <div class="col-lg-5">
                    <section class="routine-panel routine-progress-panel">
                        <div class="routine-panel-heading">
                            <div>
                                <span class="routine-section-kicker">YOUR ACHIEVEMENTS</span>
                                <h3><?= $isToday ? 'Today so far' : 'Day review' ?></h3>
                                <p>Progress is progress, no matter how small.</p>
                            </div>
                            <div class="routine-heading-icon cyan-icon">
                                <i class="bi bi-trophy"></i>
                            </div>
                        </div>

                        <?php if (empty($items)): ?>
                            <div class="routine-no-items">
                                <i class="bi bi-emoji-smile"></i>
                                <strong>No tasks to review.</strong>
                                <span>Your next plan starts here.</span>
                            </div>
                        <?php else: ?>
                            <div class="routine-progress-number">
                                <strong id="summaryPercent"><?= (int) $percent ?>%</strong>
                                <span><b id="summaryDone"><?= (int) $done ?></b> of
                                    <b id="totalCount"><?= (int) $planned ?></b> completed</span>
                            </div>

                            <div class="routine-progress-track"
                                 id="routineProgress"
                                 role="progressbar"
                                 aria-label="Routine completion"
                                 aria-valuenow="<?= (int) $percent ?>"
                                 aria-valuemin="0"
                                 aria-valuemax="100">
                                <div class="routine-progress-fill"
                                     id="routineBar"
                                     style="width: <?= (int) $percent ?>%;"></div>
                            </div>

                            <div class="routine-verdict">
                                <div class="routine-verdict-icon">
                                    <i class="bi bi-heart-fill"></i>
                                </div>
                                <p id="routineVerdict"><?= e(routine_verdict($percent)) ?></p>
                            </div>

                            <div class="routine-left-heading">
                                <span><?= e($leftLabel) ?></span>
                                <i class="bi bi-hourglass-split"></i>
                            </div>

                            <ul class="routine-left-list" id="leftList">
                                <?php foreach ($items as $it): ?>
                                    <?php if ((int) $it['done'] !== 1): ?>
                                        <li class="d-flex justify-content-between gap-2">
                                            <span>
                                                <i class="bi bi-circle me-2"></i>
                                                <?= e($it['title']) ?>
                                            </span>
                                            <small><?= e(date('g:i A', strtotime($it['time_of_day']))) ?></small>
                                        </li>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </ul>

                            <p class="routine-all-done text-success mb-0 <?= $done === $planned ? '' : 'd-none' ?>"
                               id="leftEmpty">
                                <i class="bi bi-check-circle-fill"></i>
                                Nothing left. You did it!
                            </p>
                        <?php endif; ?>
                    </section>
                </div>
            </div>
        </div>

        <!-- Last 7 days -->
        <section class="routine-panel routine-week-panel">
            <div class="routine-panel-heading">
                <div>
                    <span class="routine-section-kicker">CONSISTENCY MATTERS</span>
                    <h3>Your last 7 days</h3>
                    <p>A little progress each day adds up.</p>
                </div>
                <div class="routine-heading-icon">
                    <i class="bi bi-calendar-week"></i>
                </div>
            </div>

            <div class="routine-week-grid">
                <?php foreach ($week as $w): ?>
                    <a href="<?= BASE_URL ?>/routine.php?date=<?= e($w['date']) ?>"
                       class="routine-week-day <?= $w['date'] === $date ? 'is-selected' : '' ?>">
                        <span class="routine-week-label"><?= e($w['label']) ?></span>
                        <strong>
                            <?= $w['percent'] === null ? '—' : (int) $w['percent'] . '%' ?>
                        </strong>
                        <div class="routine-week-track">
                            <div style="width: <?= (int) ($w['percent'] ?? 0) ?>%;"></div>
                        </div>
                        <small>
                            <?= $w['planned'] > 0
                                ? (int) $w['done'] . '/' . (int) $w['planned'] . ' done'
                                : 'No tasks' ?>
                        </small>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

    <?php endif; ?>

    <div class="routine-footer-note">
        <i class="bi bi-stars"></i>
        Progress, not perfection. Keep showing up for yourself.
    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
