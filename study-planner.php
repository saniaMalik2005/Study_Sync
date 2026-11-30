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

// Subject list (form er dropdown er jonno)
try {
    $subjects = $subjectModel->getAllByUser($userId);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $subjects = [];
    $errors[] = 'Could not load subjects. Please try again.';
}

// ---------- Edit mode: ?edit=5 ----------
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
            'start_time' => substr($item['start_time'], 0, 5),   // 10:00:00 -> 10:00
            'end_time'   => substr($item['end_time'], 0, 5),
        ];
    } else {
        set_flash('warning', 'Study session not found.');
        redirect('study-planner.php');
    }
}

// ---------- Form submit ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid form submission. Please try again.');
        redirect('study-planner.php');
    }

    $action = $_POST['action'] ?? '';

    // ----- Delete -----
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

    // ----- Create / Update -----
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

        // Shesh somoy shuru er pore hote hobe ("HH:MM" string tulona kora jay)
        if (empty($errors) && $form['end_time'] <= $form['start_time']) {
            $errors[] = 'End time must be after start time.';
        }

        if (empty($errors)) {
            try {
                // Subject ta ki sotti-i ei user er? (ownership check)
                if (!$subjectModel->findForUser($form['subject_id'], $userId)) {
                    $errors[] = 'Please choose one of your subjects.';
                } else {
                    $startDb = $form['start_time'] . ':00';
                    $endDb   = $form['end_time'] . ':00';

                    if ($action === 'create') {
                        $result = $sessionModel->create(
                            $userId, $form['subject_id'], $form['title'],
                            $form['study_date'], $startDb, $endDb
                        );
                    } elseif ($sessionModel->findForUser($editId, $userId)) {
                        $result = $sessionModel->update(
                            $editId, $userId, $form['subject_id'], $form['title'],
                            $form['study_date'], $startDb, $endDb
                        );
                    } else {
                        set_flash('warning', 'Study session not found.');
                        redirect('study-planner.php');
                    }

                    if ($result['ok']) {
                        set_flash('success', $action === 'create' ? 'Study session added.' : 'Study session updated.');
                        redirect('study-planner.php');
                    }

                    // Real rule: somoy mile geche
                    $c = $result['conflict'];
                    $errors[] = 'This time overlaps with "' . $c['title'] . '" ('
                              . date('g:i A', strtotime($c['start_time'])) . ' - '
                              . date('g:i A', strtotime($c['end_time'])) . '). Please choose another time.';
                }
            } catch (PDOException $ex) {
                error_log($ex->getMessage());
                $errors[] = 'Something went wrong, try again.';
            }
        }
    }
}

// ---------- List (upcoming / past / all) ----------
$when = in_array($_GET['when'] ?? '', ['upcoming', 'past', 'all'], true) ? $_GET['when'] : 'upcoming';

try {
    $sessions = $sessionModel->getByUser($userId, $when, $today);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $sessions = [];
    $errors[] = 'Could not load study sessions. Please try again.';
}

$pageTitle = 'Study Planner';
require_once __DIR__ . '/includes/header.php';
?>

<h2 class="mb-4">Study Planner</h2>

<div class="row g-4">

    <!-- Add / Edit form -->
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h5 class="card-title mb-3"><?= $editId ? 'Edit Study Session' : 'Add Study Session' ?></h5>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if (empty($subjects)): ?>
                    <div class="alert alert-warning mb-0">
                        You need a subject first.
                        <a href="<?= BASE_URL ?>/subjects.php">Add a subject</a>
                    </div>
                <?php else: ?>
                    <form id="sessionForm" method="POST" action="<?= BASE_URL ?>/study-planner.php" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= $editId ? 'update' : 'create' ?>">
                        <?php if ($editId): ?>
                            <input type="hidden" name="id" value="<?= (int)$editId ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="session_title" class="form-label">Title</label>
                            <input type="text" class="form-control" id="session_title" name="title"
                                   value="<?= e($form['title']) ?>" maxlength="200" required>
                            <div class="invalid-feedback">Title cannot be empty.</div>
                        </div>

                        <div class="mb-3">
                            <label for="session_subject" class="form-label">Subject</label>
                            <select class="form-select" id="session_subject" name="subject_id" required>
                                <option value="">Choose a subject</option>
                                <?php foreach ($subjects as $s): ?>
                                    <option value="<?= (int)$s['id'] ?>" <?= (int)$form['subject_id'] === (int)$s['id'] ? 'selected' : '' ?>>
                                        <?= e($s['subject_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Please choose a subject.</div>
                        </div>

                        <div class="mb-3">
                            <label for="session_date" class="form-label">Date</label>
                            <input type="date" class="form-control" id="session_date" name="study_date"
                                   value="<?= e($form['study_date']) ?>" required>
                            <div class="invalid-feedback">Please choose a date.</div>
                        </div>

                        <div class="row">
                            <div class="col-6 mb-3">
                                <label for="session_start" class="form-label">Start</label>
                                <input type="time" class="form-control" id="session_start" name="start_time"
                                       value="<?= e($form['start_time']) ?>" required>
                                <div class="invalid-feedback">Choose a start time.</div>
                            </div>
                            <div class="col-6 mb-3">
                                <label for="session_end" class="form-label">End</label>
                                <input type="time" class="form-control" id="session_end" name="end_time"
                                       value="<?= e($form['end_time']) ?>" required>
                                <div class="invalid-feedback" id="endTimeFeedback">End time must be after start time.</div>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary"><?= $editId ? 'Update' : 'Add Session' ?></button>
                        <?php if ($editId): ?>
                            <a href="<?= BASE_URL ?>/study-planner.php" class="btn btn-outline-secondary">Cancel</a>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- List -->
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-body p-4">

                <ul class="nav nav-pills mb-3">
                    <?php foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'all' => 'All'] as $key => $label): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $when === $key ? 'active' : '' ?>"
                               href="<?= BASE_URL ?>/study-planner.php?when=<?= e($key) ?>"><?= e($label) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if (empty($sessions)): ?>
                    <p class="text-muted mb-0">No study sessions found.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Title</th>
                                    <th>Subject</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sessions as $row): ?>
                                    <tr>
                                        <td class="text-nowrap">
                                            <?= e(date('d M Y', strtotime($row['study_date']))) ?>
                                            <?php if ($row['study_date'] === $today): ?>
                                                <span class="badge bg-primary">Today</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-nowrap">
                                            <?= e(date('g:i A', strtotime($row['start_time']))) ?>
                                            - <?= e(date('g:i A', strtotime($row['end_time']))) ?>
                                        </td>
                                        <td class="fw-semibold"><?= e($row['title']) ?></td>
                                        <td><?= e($row['subject_name']) ?></td>
                                        <td class="text-end text-nowrap">
                                            <a href="<?= BASE_URL ?>/study-planner.php?edit=<?= (int)$row['id'] ?>"
                                               class="btn btn-sm btn-outline-primary">Edit</a>
                                            <form method="POST" action="<?= BASE_URL ?>/study-planner.php"
                                                  class="d-inline delete-session-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>