<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/StudySession.php';
require_once __DIR__ . '/classes/Subject.php';

require_login();

$sessionModel = new StudySession();
$subjectModel = new Subject();
$userId       = (int)$_SESSION['user_id'];
$today        = date('Y-m-d');

$errors = [];
$editId = null;

$form = [
    'subject_id' => 0,
    'title'      => '',
    'study_date' => '',
    'start_time' => '',
    'end_time'   => '',
];

try {
    $subjects = $subjectModel->getAllByUser($userId);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $subjects = [];
    $errors[] = 'Could not load subjects. Please try again.';
}

// Edit mode
if (isset($_GET['edit'])) {
    try {
        $item = $sessionModel->findForUser((int)$_GET['edit'], $userId);
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $item = null;
    }

    if ($item) {
        $editId = (int)$item['id'];
        $form = [
            'subject_id' => (int)$item['subject_id'],
            'title'      => $item['title'],
            'study_date' => $item['study_date'],
            'start_time' => substr($item['start_time'], 0, 5),
            'end_time'   => substr($item['end_time'], 0, 5),
        ];
    } else {
        set_flash('warning', 'Study session not found.');
        redirect('study-planner.php');
    }
}

// Form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid form submission. Please try again.');
        redirect('study-planner.php');
    }

    $action = $_POST['action'] ?? '';

    // Delete
    if ($action === 'delete') {
        try {
            if ($sessionModel->delete((int)($_POST['id'] ?? 0), $userId)) {
                set_flash('success', 'Study session deleted.');
            } else {
                set_flash('warning', 'Study session not found.');
            }
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            set_flash('danger', 'Something went wrong, try again.');
        }

        redirect('study-planner.php');
    }

    // Create / Update
    if ($action === 'create' || $action === 'update') {
        $editId = $action === 'update' ? (int)($_POST['id'] ?? 0) : null;

        $form = [
            'subject_id' => (int)($_POST['subject_id'] ?? 0),
            'title'      => trim($_POST['title'] ?? ''),
            'study_date' => trim($_POST['study_date'] ?? ''),
            'start_time' => trim($_POST['start_time'] ?? ''),
            'end_time'   => trim($_POST['end_time'] ?? ''),
        ];

        if ($form['title'] === '') {
            $errors[] = 'Title cannot be empty.';
        } elseif (mb_strlen($form['title']) > 200) {
            $errors[] = 'Title must be 200 characters or less.';
        }

        $date = DateTime::createFromFormat('Y-m-d', $form['study_date']);
        if (!$date || $date->format('Y-m-d') !== $form['study_date']) {
            $errors[] = 'Please choose a valid date.';
        }

        $start = DateTime::createFromFormat('H:i', $form['start_time']);
        if (!$start || $start->format('H:i') !== $form['start_time']) {
            $errors[] = 'Please choose a valid start time.';
        }

        $end = DateTime::createFromFormat('H:i', $form['end_time']);
        if (!$end || $end->format('H:i') !== $form['end_time']) {
            $errors[] = 'Please choose a valid end time.';
        }

        if (empty($errors) && $form['end_time'] <= $form['start_time']) {
            $errors[] = 'End time must be after start time.';
        }

        if (empty($errors)) {
            try {
                if (!$subjectModel->findForUser($form['subject_id'], $userId)) {
                    $errors[] = 'Please choose one of your subjects.';
                } else {
                    $startDb = $form['start_time'] . ':00';
                    $endDb   = $form['end_time'] . ':00';

                    if ($action === 'create') {
                        $result = $sessionModel->create(
                            $userId,
                            $form['subject_id'],
                            $form['title'],
                            $form['study_date'],
                            $startDb,
                            $endDb
                        );
                    } elseif ($sessionModel->findForUser($editId, $userId)) {
                        $result = $sessionModel->update(
                            $editId,
                            $userId,
                            $form['subject_id'],
                            $form['title'],
                            $form['study_date'],
                            $startDb,
                            $endDb
                        );
                    } else {
                        set_flash('warning', 'Study session not found.');
                        redirect('study-planner.php');
                    }

                    if ($result['ok']) {
                        set_flash(
                            'success',
                            $action === 'create' ? 'Study session added.' : 'Study session updated.'
                        );
                        redirect('study-planner.php');
                    }

                    $c = $result['conflict'];
                    $errors[] = 'This time overlaps with "' . $c['title'] . '" ('
                        . date('g:i A', strtotime($c['start_time'])) . ' - '
                        . date('g:i A', strtotime($c['end_time']))
                        . '). Please choose another time.';
                }
            } catch (PDOException $ex) {
                error_log($ex->getMessage());
                $errors[] = 'Something went wrong, try again.';
            }
        }
    }
}

// Session list
$when = in_array($_GET['when'] ?? '', ['upcoming', 'past', 'all'], true)
    ? $_GET['when']
    : 'upcoming';

try {
    $sessions = $sessionModel->getByUser($userId, $when, $today);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $sessions = [];
    $errors[] = 'Could not load study sessions. Please try again.';
}

$pageTitle = 'Study Planner';
$pageCss = 'study-planner.css';

require_once __DIR__ . '/includes/header.php';

$totalSessions = count($sessions);
$todaySessions = 0;
$upcomingSessions = 0;

foreach ($sessions as $session) {
    if ($session['study_date'] === $today) {
        $todaySessions++;
    }
    if ($session['study_date'] >= $today) {
        $upcomingSessions++;
    }
}
?>

<div class="planner-page">

    <section class="planner-hero">
        <div class="planner-hero-content">
            <div class="planner-eyebrow">
                <span class="planner-eyebrow-dot"></span>
                YOUR PERSONAL STUDY SPACE
            </div>

            <h1>Plan your time.<br><span>Own your progress.</span></h1>

            <p>Build a focused routine, organize your study sessions, and make every hour count.</p>

            <div class="planner-hero-meta">
                <span class="planner-meta-icon">✦</span>
                Stay consistent. Keep growing.
            </div>
        </div>

        <div class="planner-hero-art" aria-hidden="true">
            <div class="planner-orbit orbit-one"></div>
            <div class="planner-orbit orbit-two"></div>
            <div class="planner-hero-clock">
                <div class="clock-center">✦</div>
                <div class="clock-hand hand-one"></div>
                <div class="clock-hand hand-two"></div>
            </div>
            <div class="planner-floating-card floating-card-one">
                <span>✦</span> Focus time
            </div>
            <div class="planner-floating-card floating-card-two">
                <span>✓</span> Stay on track
            </div>
        </div>
    </section>

    <section class="planner-stats">
        <div class="planner-stat-card">
            <div class="planner-stat-icon purple">▦</div>
            <div>
                <span class="planner-stat-label">Sessions shown</span>
                <strong><?= $totalSessions ?></strong>
            </div>
        </div>

        <div class="planner-stat-card">
            <div class="planner-stat-icon cyan">◷</div>
            <div>
                <span class="planner-stat-label">Today's sessions</span>
                <strong><?= $todaySessions ?></strong>
            </div>
        </div>

        <div class="planner-stat-card">
            <div class="planner-stat-icon pink">↗</div>
            <div>
                <span class="planner-stat-label">Upcoming in view</span>
                <strong><?= $upcomingSessions ?></strong>
            </div>
        </div>
    </section>

    <div class="planner-layout">

        <!-- Add / Edit session -->
        <section class="planner-panel planner-form-panel">
            <div class="planner-panel-heading">
                <div>
                    <span class="planner-section-kicker"><?= $editId ? 'UPDATE YOUR PLAN' : 'MAKE IT HAPPEN' ?></span>
                    <h2><?= $editId ? 'Edit session' : 'Create a session' ?></h2>
                    <p><?= $editId ? 'Adjust your study schedule.' : 'Add a new block to your study routine.' ?></p>
                </div>
                <div class="planner-heading-icon"><?= $editId ? '✎' : '+' ?></div>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="planner-alert">
                    <div class="planner-alert-icon">!</div>
                    <div>
                        <strong>Please check the following</strong>
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (empty($subjects)): ?>
                <div class="planner-empty-subject">
                    <div class="planner-empty-icon">▤</div>
                    <h3>One more step!</h3>
                    <p>You need to add a subject before creating a study session.</p>
                    <a href="<?= BASE_URL ?>/subjects.php" class="planner-primary-btn">
                        Add a subject <span>→</span>
                    </a>
                </div>
            <?php else: ?>
                <form id="sessionForm" method="POST" action="<?= BASE_URL ?>/study-planner.php" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editId ? 'update' : 'create' ?>">

                    <?php if ($editId): ?>
                        <input type="hidden" name="id" value="<?= (int)$editId ?>">
                    <?php endif; ?>

                    <div class="planner-field">
                        <label for="session_title">Session title</label>
                        <input
                            type="text"
                            id="session_title"
                            name="title"
                            placeholder="e.g. Prepare for mathematics exam"
                            value="<?= e($form['title']) ?>"
                            maxlength="200"
                            required
                        >
                    </div>

                    <div class="planner-field">
                        <label for="session_subject">Choose subject</label>
                        <select id="session_subject" name="subject_id" required>
                            <option value="">Select a subject</option>
                            <?php foreach ($subjects as $s): ?>
                                <option
                                    value="<?= (int)$s['id'] ?>"
                                    <?= (int)$form['subject_id'] === (int)$s['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($s['subject_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="planner-field">
                        <label for="session_date">Study date</label>
                        <input
                            type="date"
                            id="session_date"
                            name="study_date"
                            value="<?= e($form['study_date']) ?>"
                            required
                        >
                    </div>

                    <div class="planner-time-grid">
                        <div class="planner-field">
                            <label for="session_start">Start time</label>
                            <input
                                type="time"
                                id="session_start"
                                name="start_time"
                                value="<?= e($form['start_time']) ?>"
                                required
                            >
                        </div>

                        <div class="planner-field">
                            <label for="session_end">End time</label>
                            <input
                                type="time"
                                id="session_end"
                                name="end_time"
                                value="<?= e($form['end_time']) ?>"
                                required
                            >
                        </div>
                    </div>

                    <div class="planner-form-hint">
                        <span>◷</span> Choose a time slot that works best for you.
                    </div>

                    <button type="submit" class="planner-primary-btn planner-submit-btn">
                        <span><?= $editId ? 'Save changes' : 'Add study session' ?></span>
                        <span class="planner-btn-arrow">→</span>
                    </button>

                    <?php if ($editId): ?>
                        <a href="<?= BASE_URL ?>/study-planner.php" class="planner-cancel-btn">Cancel editing</a>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </section>

        <!-- Session list -->
        <section class="planner-panel planner-sessions-panel">
            <div class="planner-panel-heading sessions-heading">
                <div>
                    <span class="planner-section-kicker">YOUR SCHEDULE</span>
                    <h2>Study sessions</h2>
                    <p>Keep an eye on what you need to get done.</p>
                </div>
                <div class="planner-heading-icon">▤</div>
            </div>

            <div class="planner-filter-tabs">
                <?php foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'all' => 'All sessions'] as $key => $label): ?>
                    <a
                        href="<?= BASE_URL ?>/study-planner.php?when=<?= e($key) ?>"
                        class="<?= $when === $key ? 'active' : '' ?>"
                    >
                        <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if (empty($sessions)): ?>
                <div class="planner-empty-state">
                    <div class="planner-empty-illustration">
                        <span>◷</span>
                        <i></i>
                    </div>
                    <h3>No sessions here yet</h3>
                    <p>
                        <?= $when === 'past'
                            ? 'Your completed schedule history will appear here.'
                            : 'Your schedule is waiting. Add a study session to get started.' ?>
                    </p>
                </div>
            <?php else: ?>
                <div class="planner-session-list">
                    <?php foreach ($sessions as $row): ?>
                        <?php
                            $isToday = $row['study_date'] === $today;
                            $isPast = $row['study_date'] < $today;
                        ?>

                        <article class="planner-session-item <?= $isPast ? 'is-past' : '' ?>">
                            <div class="planner-session-date">
                                <span class="session-day">
                                    <?= e(date('d', strtotime($row['study_date']))) ?>
                                </span>
                                <span class="session-month">
                                    <?= e(date('M', strtotime($row['study_date']))) ?>
                                </span>
                            </div>

                            <div class="planner-session-details">
                                <div class="planner-session-title-row">
                                    <h3><?= e($row['title']) ?></h3>
                                    <?php if ($isToday): ?>
                                        <span class="planner-today-badge">TODAY</span>
                                    <?php elseif ($isPast): ?>
                                        <span class="planner-past-badge">PAST</span>
                                    <?php endif; ?>
                                </div>

                                <div class="planner-session-info">
                                    <span class="session-subject">
                                        <span>▤</span> <?= e($row['subject_name']) ?>
                                    </span>
                                    <span class="session-time">
                                        <span>◷</span>
                                        <?= e(date('g:i A', strtotime($row['start_time']))) ?>
                                        – <?= e(date('g:i A', strtotime($row['end_time']))) ?>
                                    </span>
                                </div>
                            </div>

                            <div class="planner-session-actions">
                                <a
                                    href="<?= BASE_URL ?>/study-planner.php?edit=<?= (int)$row['id'] ?>"
                                    class="planner-edit-btn"
                                    aria-label="Edit session"
                                >✎</a>

                                <form
                                    method="POST"
                                    action="<?= BASE_URL ?>/study-planner.php"
                                    class="delete-session-form"
                                >
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <button type="submit" class="planner-delete-btn" aria-label="Delete session">×</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="planner-bottom-note">
        <span>✦</span>
        <p>A little progress each day adds up to big results.</p>
    </div>

</div>

<script>
document.querySelectorAll('.delete-session-form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        if (!confirm('Are you sure you want to delete this study session?')) {
            event.preventDefault();
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>