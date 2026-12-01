<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/Assignment.php';
require_once __DIR__ . '/classes/Subject.php';

require_login();

$assignmentModel = new Assignment();
$subjectModel    = new Subject();
$userId          = (int)$_SESSION['user_id'];

$priorities = ['low', 'medium', 'high'];
$statuses   = ['pending', 'in_progress', 'completed'];

$errors = [];
$editId = null;
$form = [
    'subject_id'  => 0,
    'title'       => '',
    'description' => '',
    'priority'    => 'medium',
    'due_date'    => '',
    'status'      => 'pending',
];

// Subject list (form ar filter dropdown er jonno)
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
        $item = $assignmentModel->findForUser((int)$_GET['edit'], $userId);
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $item = null;
    }

    if ($item) {
        $editId = (int)$item['id'];
        $form = [
            'subject_id'  => (int)$item['subject_id'],
            'title'       => $item['title'],
            'description' => $item['description'] ?? '',
            'priority'    => $item['priority'],
            'due_date'    => $item['due_date'],
            'status'      => $item['status'],
        ];
    } else {
        set_flash('warning', 'Assignment not found.');
        redirect('assignments.php');
    }
}

// ---------- Form submit ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid form submission. Please try again.');
        redirect('assignments.php');
    }

    $action = $_POST['action'] ?? '';

    // ----- Delete (JS bondho thakle ei normal form-ta kaj korbe) -----
    if ($action === 'delete') {
        try {
            if ($assignmentModel->delete((int)($_POST['id'] ?? 0), $userId)) {
                set_flash('success', 'Assignment deleted.');
            } else {
                set_flash('warning', 'Assignment not found.');
            }
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            set_flash('danger', 'Something went wrong, try again.');
        }
        redirect('assignments.php');
    }

    // ----- Create / Update -----
    if ($action === 'create' || $action === 'update') {
        $editId = $action === 'update' ? (int)($_POST['id'] ?? 0) : null;

        $form = [
            'subject_id'  => (int)($_POST['subject_id'] ?? 0),
            'title'       => trim($_POST['title'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'priority'    => $_POST['priority'] ?? '',
            'due_date'    => trim($_POST['due_date'] ?? ''),
            'status'      => $_POST['status'] ?? '',
        ];

        if ($form['title'] === '') {
            $errors[] = 'Title cannot be empty.';
        } elseif (mb_strlen($form['title']) > 200) {
            $errors[] = 'Title must be 200 characters or less.';
        }

        if (mb_strlen($form['description']) > 2000) {
            $errors[] = 'Description must be 2000 characters or less.';
        }

        if (!in_array($form['priority'], $priorities, true)) {
            $errors[] = 'Please choose a valid priority.';
        }

        if (!in_array($form['status'], $statuses, true)) {
            $errors[] = 'Please choose a valid status.';
        }

        $date = DateTime::createFromFormat('Y-m-d', $form['due_date']);
        if (!$date || $date->format('Y-m-d') !== $form['due_date']) {
            $errors[] = 'Please choose a valid due date.';
        }

        if (empty($errors)) {
            try {
                // Subject ta ki sotti-i ei user er? (ownership check)
                if (!$subjectModel->findForUser($form['subject_id'], $userId)) {
                    $errors[] = 'Please choose one of your subjects.';
                } elseif ($action === 'create') {
                    $assignmentModel->create(
                        $userId, $form['subject_id'], $form['title'], $form['description'],
                        $form['priority'], $form['due_date'], $form['status']
                    );
                    set_flash('success', 'Assignment added.');
                    redirect('assignments.php');
                } else {
                    if ($assignmentModel->findForUser($editId, $userId)) {
                        $assignmentModel->update(
                            $editId, $userId, $form['subject_id'], $form['title'], $form['description'],
                            $form['priority'], $form['due_date'], $form['status']
                        );
                        set_flash('success', 'Assignment updated.');
                    } else {
                        set_flash('warning', 'Assignment not found.');
                    }
                    redirect('assignments.php');
                }
            } catch (PDOException $ex) {
                error_log($ex->getMessage());
                $errors[] = 'Something went wrong, try again.';
            }
        }
    }
}

// ---------- Search, filter, pagination (URL theke ashe) ----------
$filters = [
    'search'     => trim($_GET['search'] ?? ''),
    'subject_id' => (int)($_GET['subject_id'] ?? 0),
    'priority'   => in_array($_GET['priority'] ?? '', $priorities, true) ? $_GET['priority'] : '',
    'status'     => in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '',
];

$perPage = 10;
$page    = max(1, (int)($_GET['page'] ?? 1));
$total   = 0;
$offset  = 0;
$totalPages = 1;
$assignments = [];

try {
    $total      = $assignmentModel->countFiltered($userId, $filters);
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page       = min($page, $totalPages);
    $offset     = ($page - 1) * $perPage;
    $assignments = $assignmentModel->getFiltered($userId, $filters, $perPage, $offset);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $errors[] = 'Could not load assignments. Please try again.';
}

// Pagination link e filter gulo thakbe
$queryBase = array_filter($filters, fn($v) => $v !== '' && $v !== 0);
$pageUrl = function (int $p) use ($queryBase): string {
    return BASE_URL . '/assignments.php?' . http_build_query($queryBase + ['page' => $p]);
};

// CSV export link: ekhon jei filter chalu ache sheta-i export hobe
$exportUrl = BASE_URL . '/export-assignments.php'
           . (empty($queryBase) ? '' : '?' . http_build_query($queryBase));

$priorityBadge = ['high' => 'danger', 'medium' => 'warning text-dark', 'low' => 'secondary'];
$today = date('Y-m-d');

$pageTitle = 'Assignments';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <h2 class="mb-0">My Assignments</h2>
    <a href="<?= e($exportUrl) ?>" class="btn btn-outline-primary">
        <i class="bi bi-download me-1"></i>Export CSV
    </a>
</div>

<!-- Search and filter -->
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" action="<?= BASE_URL ?>/assignments.php" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label for="search" class="form-label small mb-1">Search title</label>
                <input type="text" class="form-control" id="search" name="search"
                       value="<?= e($filters['search']) ?>" placeholder="e.g. Chapter 3">
            </div>
            <div class="col-md-3">
                <label for="f_subject" class="form-label small mb-1">Subject</label>
                <select class="form-select" id="f_subject" name="subject_id">
                    <option value="0">All subjects</option>
                    <?php foreach ($subjects as $s): ?>
                        <option value="<?= (int)$s['id'] ?>" <?= $filters['subject_id'] === (int)$s['id'] ? 'selected' : '' ?>>
                            <?= e($s['subject_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="f_priority" class="form-label small mb-1">Priority</label>
                <select class="form-select" id="f_priority" name="priority">
                    <option value="">All</option>
                    <?php foreach ($priorities as $p): ?>
                        <option value="<?= e($p) ?>" <?= $filters['priority'] === $p ? 'selected' : '' ?>><?= e(ucfirst($p)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="f_status" class="form-label small mb-1">Status</label>
                <select class="form-select" id="f_status" name="status">
                    <option value="">All</option>
                    <?php foreach ($statuses as $st): ?>
                        <option value="<?= e($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>>
                            <?= e(ucwords(str_replace('_', ' ', $st))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
                <a href="<?= BASE_URL ?>/assignments.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-4">

    <!-- Add / Edit form -->
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h5 class="card-title mb-3"><?= $editId ? 'Edit Assignment' : 'Add Assignment' ?></h5>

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
                    <form id="assignmentForm" method="POST" action="<?= BASE_URL ?>/assignments.php" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= $editId ? 'update' : 'create' ?>">
                        <?php if ($editId): ?>
                            <input type="hidden" name="id" value="<?= (int)$editId ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="title" class="form-label">Title</label>
                            <input type="text" class="form-control" id="title" name="title"
                                   value="<?= e($form['title']) ?>" maxlength="200" required>
                            <div class="invalid-feedback">Title cannot be empty.</div>
                        </div>

                        <div class="mb-3">
                            <label for="subject_id" class="form-label">Subject</label>
                            <select class="form-select" id="subject_id" name="subject_id" required>
                                <option value="">Choose a subject</option>
                                <?php foreach ($subjects as $s): ?>
                                    <option value="<?= (int)$s['id'] ?>" <?= (int)$form['subject_id'] === (int)$s['id'] ? 'selected' : '' ?>>
                                        <?= e($s['subject_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Please choose a subject.</div>
                        </div>

                        <div class="row">
                            <div class="col-6 mb-3">
                                <label for="priority" class="form-label">Priority</label>
                                <select class="form-select" id="priority" name="priority">
                                    <?php foreach ($priorities as $p): ?>
                                        <option value="<?= e($p) ?>" <?= $form['priority'] === $p ? 'selected' : '' ?>><?= e(ucfirst($p)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6 mb-3">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <?php foreach ($statuses as $st): ?>
                                        <option value="<?= e($st) ?>" <?= $form['status'] === $st ? 'selected' : '' ?>>
                                            <?= e(ucwords(str_replace('_', ' ', $st))) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="due_date" class="form-label">Due Date</label>
                            <input type="date" class="form-control" id="due_date" name="due_date"
                                   value="<?= e($form['due_date']) ?>" required>
                            <div class="invalid-feedback">Please choose a due date.</div>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Description (optional)</label>
                            <textarea class="form-control" id="description" name="description"
                                      rows="3" maxlength="2000"><?= e($form['description']) ?></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary"><?= $editId ? 'Update' : 'Add Assignment' ?></button>
                        <?php if ($editId): ?>
                            <a href="<?= BASE_URL ?>/assignments.php" class="btn btn-outline-secondary">Cancel</a>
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
                <?php if (empty($assignments)): ?>
                    <p class="text-muted mb-0">No assignments found.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle" id="assignmentsTable" data-today="<?= e($today) ?>">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    <th>Subject</th>
                                    <th>Priority</th>
                                    <th>Due</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($assignments as $a): ?>
                                    <?php $overdue = $a['status'] !== 'completed' && $a['due_date'] < $today; ?>
                                    <tr data-id="<?= (int)$a['id'] ?>" data-due="<?= e($a['due_date']) ?>">
                                        <td class="fw-semibold"><?= e($a['title']) ?></td>
                                        <td><?= e($a['subject_name']) ?></td>
                                        <td><span class="badge bg-<?= $priorityBadge[$a['priority']] ?>"><?= e(ucfirst($a['priority'])) ?></span></td>
                                        <td class="text-nowrap">
                                            <?= e(date('d M Y', strtotime($a['due_date']))) ?>
                                            <span class="badge bg-danger overdue-badge <?= $overdue ? '' : 'd-none' ?>">Overdue</span>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <select class="form-select form-select-sm js-status-select" style="min-width: 130px;"
                                                        data-id="<?= (int)$a['id'] ?>" data-original="<?= e($a['status']) ?>"
                                                        aria-label="Change status">
                                                    <?php foreach ($statuses as $st): ?>
                                                        <option value="<?= e($st) ?>" <?= $a['status'] === $st ? 'selected' : '' ?>>
                                                            <?= e(ucwords(str_replace('_', ' ', $st))) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <span class="spinner-border spinner-border-sm text-primary d-none js-row-spinner" role="status"></span>
                                            </div>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="<?= BASE_URL ?>/assignments.php?edit=<?= (int)$a['id'] ?>"
                                               class="btn btn-sm btn-outline-primary">Edit</a>
                                            <form method="POST" action="<?= BASE_URL ?>/assignments.php"
                                                  class="d-inline delete-assignment-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center mt-3">
                        <small class="text-muted">
                            Showing <?= $offset + 1 ?>-<?= $offset + count($assignments) ?> of <?= $total ?>
                        </small>

                        <?php if ($totalPages > 1): ?>
                            <nav>
                                <ul class="pagination pagination-sm mb-0">
                                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                        <a class="page-link" href="<?= e($pageUrl($page - 1)) ?>">Prev</a>
                                    </li>
                                    <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                            <a class="page-link" href="<?= e($pageUrl($p)) ?>"><?= $p ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                        <a class="page-link" href="<?= e($pageUrl($page + 1)) ?>">Next</a>
                                    </li>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>