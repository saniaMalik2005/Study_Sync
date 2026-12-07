<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/Routine.php';

require_login();

$routine = new Routine();
$userId  = (int)$_SESSION['user_id'];
$today   = date('Y-m-d');

$errors = [];
$editId = null;
$form   = ['title' => '', 'time_of_day' => '', 'days' => array_keys(Routine::DAYS)];

// ---------- Edit mode: ?edit=5 ----------
if (isset($_GET['edit'])) {
    try {
        $item = $routine->findForUser((int)$_GET['edit'], $userId);
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $item = null;
    }

    if ($item) {
        $editId = (int)$item['id'];
        $form = [
            'title'       => $item['title'],
            'time_of_day' => substr($item['time_of_day'], 0, 5),
            'days'        => Routine::daysFromMask((int)$item['days_mask']),
        ];
    } else {
        set_flash('warning', 'Routine item not found.');
        redirect('routine-manage.php');
    }
}

// ---------- Form submit ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid form submission. Please try again.');
        redirect('routine-manage.php');
    }

    $action = $_POST['action'] ?? '';

    try {
        // ----- Namuna routine -----
        if ($action === 'seed') {
            if ($routine->seedDefaults($userId, $today)) {
                set_flash('success', 'Sample routine added. Change it to match your day.');
            } else {
                set_flash('warning', 'You already have routine items.');
            }
            redirect('routine.php');
        }

        // ----- Mucha -----
        if ($action === 'delete') {
            if ($routine->delete((int)($_POST['id'] ?? 0), $userId)) {
                set_flash('success', 'Routine item deleted.');
            } else {
                set_flash('warning', 'Routine item not found.');
            }
            redirect('routine-manage.php');
        }

        // ----- Create / Update -----
        if ($action === 'create' || $action === 'update') {
            $editId = $action === 'update' ? (int)($_POST['id'] ?? 0) : null;

            $title = trim($_POST['title'] ?? '');
            $time  = trim($_POST['time_of_day'] ?? '');

            // Din gulo: 1..7 er moddhe hote hobe, mask banai
            $mask = 0;
            $days = [];
            foreach ((array)($_POST['days'] ?? []) as $d) {
                $d = (int)$d;
                if ($d >= 1 && $d <= 7 && !in_array($d, $days, true)) {
                    $days[] = $d;
                    $mask  |= 1 << ($d - 1);
                }
            }

            $form = ['title' => $title, 'time_of_day' => $time, 'days' => $days];

            if ($title === '') {
                $errors[] = 'Name cannot be empty.';
            } elseif (mb_strlen($title) > 120) {
                $errors[] = 'Name must be 120 characters or less.';
            }

            $t = DateTime::createFromFormat('H:i', $time);
            if (!$t || $t->format('H:i') !== $time) {
                $errors[] = 'Please choose a valid time.';
            }

            if ($mask === 0) {
                $errors[] = 'Choose at least one day.';
            }

            if (empty($errors)) {
                if ($action === 'create') {
                    if ($routine->countItems($userId) >= Routine::MAX_ITEMS) {
                        $errors[] = 'You can have at most ' . Routine::MAX_ITEMS . ' routine items.';
                    } else {
                        $routine->create($userId, $title, $time . ':00', $mask, $today);
                        set_flash('success', 'Routine item added.');
                        redirect('routine-manage.php');
                    }
                } else {
                    if ($routine->findForUser($editId, $userId)) {
                        $routine->update($editId, $userId, $title, $time . ':00', $mask);
                        set_flash('success', 'Routine item updated.');
                    } else {
                        set_flash('warning', 'Routine item not found.');
                    }
                    redirect('routine-manage.php');
                }
            }
        }
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $errors[] = 'Something went wrong, try again.';
    }
}

// ---------- List ----------
try {
    $items = $routine->allItems($userId);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $items    = [];
    $errors[] = 'Could not load your routine. Please try again.';
}

$extraScripts = '<script src="' . BASE_URL . '/assets/js/routine.js?v='
              . filemtime(__DIR__ . '/assets/js/routine.js') . '"></script>';

$pageTitle = 'My Routine';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h2 class="mb-0">My Routine</h2>
        <p class="text-muted mb-0">Set what you want to do every day, and on which days.</p>
    </div>
    <a href="<?= BASE_URL ?>/routine.php" class="btn btn-primary">
        <i class="bi bi-check2-square me-1"></i>Today's checklist
    </a>
</div>

<div class="row g-4">

    <!-- Form -->
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body p-4">
                <h5 class="card-title mb-3"><?= $editId ? 'Edit Item' : 'Add Item' ?></h5>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form id="routineForm" method="POST" action="<?= BASE_URL ?>/routine-manage.php" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editId ? 'update' : 'create' ?>">
                    <?php if ($editId): ?>
                        <input type="hidden" name="id" value="<?= (int)$editId ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="routine_title" class="form-label">What</label>
                        <input type="text" class="form-control" id="routine_title" name="title"
                               value="<?= e($form['title']) ?>" maxlength="120"
                               placeholder="e.g. Wake up, Exercise, Read 20 pages" required>
                        <div class="invalid-feedback">Name cannot be empty.</div>
                    </div>

                    <div class="mb-3">
                        <label for="routine_time" class="form-label">When</label>
                        <input type="time" class="form-control" id="routine_time" name="time_of_day"
                               value="<?= e($form['time_of_day']) ?>" required>
                        <div class="invalid-feedback">Please choose a time.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label d-block">Which days</label>
                        <div class="d-flex flex-wrap gap-1" id="routineDays">
                            <?php foreach (Routine::DAYS as $n => $label): ?>
                                <input type="checkbox" class="btn-check" id="day<?= (int)$n ?>" name="days[]"
                                       value="<?= (int)$n ?>" autocomplete="off"
                                       <?= in_array($n, $form['days'], true) ? 'checked' : '' ?>>
                                <label class="btn btn-outline-primary btn-sm" for="day<?= (int)$n ?>"><?= e($label) ?></label>
                            <?php endforeach; ?>
                        </div>
                        <div class="text-danger small mt-1 d-none" id="daysError">Choose at least one day.</div>
                    </div>

                    <button type="submit" class="btn btn-primary"><?= $editId ? 'Update' : 'Add Item' ?></button>
                    <?php if ($editId): ?>
                        <a href="<?= BASE_URL ?>/routine-manage.php" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- List -->
    <div class="col-lg-8">
        <div class="card">
            <div class="card-body p-4">
                <?php if (empty($items)): ?>
                    <div class="text-center py-4">
                        <div class="feature-icon mx-auto mb-3"><i class="bi bi-sunrise"></i></div>
                        <h5>No routine yet</h5>
                        <p class="text-muted">Add your first item, or start from a sample routine and change it.</p>

                        <form method="POST" action="<?= BASE_URL ?>/routine-manage.php" class="d-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="seed">
                            <button type="submit" class="btn btn-outline-primary">
                                <i class="bi bi-magic me-1"></i>Use a sample routine
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Time</th>
                                    <th>What</th>
                                    <th>Days</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $it): ?>
                                    <?php $itemDays = Routine::daysFromMask((int)$it['days_mask']); ?>
                                    <tr>
                                        <td class="text-nowrap"><?= e(date('g:i A', strtotime($it['time_of_day']))) ?></td>
                                        <td class="fw-semibold"><?= e($it['title']) ?></td>
                                        <td>
                                            <?php if (count($itemDays) === 7): ?>
                                                <span class="badge bg-primary">Every day</span>
                                            <?php else: ?>
                                                <?php foreach ($itemDays as $n): ?>
                                                    <span class="badge bg-secondary"><?= e(Routine::DAYS[$n]) ?></span>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="<?= BASE_URL ?>/routine-manage.php?edit=<?= (int)$it['id'] ?>"
                                               class="btn btn-sm btn-outline-primary">Edit</a>
                                            <form method="POST" action="<?= BASE_URL ?>/routine-manage.php" class="d-inline"
                                                  onsubmit="return confirm('Delete this routine item and its history?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-muted small mt-3 mb-0">
                        <?= count($items) ?> of <?= (int)Routine::MAX_ITEMS ?> items.
                        Changing the days of an item also changes how past days are counted.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>