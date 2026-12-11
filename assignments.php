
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

// Load subjects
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

// Form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid form submission. Please try again.');
        redirect('assignments.php');
    }

    $action = $_POST['action'] ?? '';

    // Delete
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

    // Create / Update
    if ($action === 'create' || $action === 'update') {

        $editId = $action === 'update'
            ? (int)($_POST['id'] ?? 0)
            : null;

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
                if (!$subjectModel->findForUser($form['subject_id'], $userId)) {
                    $errors[] = 'Please choose one of your subjects.';

                } elseif ($action === 'create') {

                    $assignmentModel->create(
                        $userId,
                        $form['subject_id'],
                        $form['title'],
                        $form['description'],
                        $form['priority'],
                        $form['due_date'],
                        $form['status']
                    );

                    set_flash('success', 'Assignment added.');
                    redirect('assignments.php');

                } else {

                    if ($assignmentModel->findForUser($editId, $userId)) {

                        $assignmentModel->update(
                            $editId,
                            $userId,
                            $form['subject_id'],
                            $form['title'],
                            $form['description'],
                            $form['priority'],
                            $form['due_date'],
                            $form['status']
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

// Search, filter and pagination
$filters = [
    'search'     => trim($_GET['search'] ?? ''),
    'subject_id' => (int)($_GET['subject_id'] ?? 0),
    'priority'   => in_array($_GET['priority'] ?? '', $priorities, true)
        ? $_GET['priority'] : '',
    'status'     => in_array($_GET['status'] ?? '', $statuses, true)
        ? $_GET['status'] : '',
];

$perPage = 10;
$page    = max(1, (int)($_GET['page'] ?? 1));
$total   = 0;
$offset  = 0;
$totalPages = 1;
$assignments = [];

try {
    $total = $assignmentModel->countFiltered($userId, $filters);

    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $assignments = $assignmentModel->getFiltered(
        $userId,
        $filters,
        $perPage,
        $offset
    );

} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $errors[] = 'Could not load assignments. Please try again.';
}

// Pagination URLs
$queryBase = array_filter(
    $filters,
    fn($v) => $v !== '' && $v !== 0
);

$pageUrl = function (int $p) use ($queryBase): string {
    return BASE_URL . '/assignments.php?' .
        http_build_query($queryBase + ['page' => $p]);
};

// CSV export URL
$exportUrl = BASE_URL . '/export-assignments.php'
    . (empty($queryBase) ? '' : '?' . http_build_query($queryBase));

$priorityBadge = [
    'high'   => 'danger',
    'medium' => 'warning text-dark',
    'low'    => 'secondary'
];

$today = date('Y-m-d');

$pageTitle = 'Assignments';
$pageCss = 'assignments.css';

require_once __DIR__ . '/includes/header.php';
?>

<div class="assignments-page">

    <!-- Page Hero -->
    <section class="assignment-hero mb-4">

        <div class="assignment-hero-content">

            <div class="assignment-eyebrow">
                <i class="bi bi-stars"></i>
                YOUR PERSONAL WORKSPACE
            </div>

            <h1>
                Assignment <span>Command Center</span>
            </h1>

            <p>
                Organize your tasks, manage deadlines and keep your study goals on track.
            </p>

            <div class="assignment-hero-meta">
                <span>
                    <i class="bi bi-journal-check"></i>
                    <?= (int)$total ?> assignments found
                </span>

                <span>
                    <i class="bi bi-calendar3"></i>
                    <?= e(date('d M Y')) ?>
                </span>
            </div>

        </div>

        <div class="assignment-hero-actions">
            <a href="<?= e($exportUrl) ?>" class="assignment-export-btn">
                <i class="bi bi-download"></i>
                Export CSV
            </a>
        </div>

        <div class="assignment-hero-decoration">
            <i class="bi bi-clipboard2-check"></i>
        </div>

    </section>


    <!-- Search and Filter -->
    <section class="assignment-filter-card mb-4">

        <div class="assignment-section-heading">
            <div class="assignment-heading-icon">
                <i class="bi bi-sliders"></i>
            </div>

            <div>
                <h5>Find your assignments</h5>
                <p>Search and filter your tasks easily.</p>
            </div>
        </div>

        <form method="GET"
              action="<?= BASE_URL ?>/assignments.php"
              class="row g-3 align-items-end">

            <div class="col-lg-3 col-md-6">
                <label for="search" class="form-label">
                    Search title
                </label>

                <div class="assignment-input-wrap">
                    <i class="bi bi-search"></i>

                    <input type="text"
                           class="form-control"
                           id="search"
                           name="search"
                           value="<?= e($filters['search']) ?>"
                           placeholder="e.g. Chapter 3">
                </div>
            </div>

            <div class="col-lg-3 col-md-6">
                <label for="f_subject" class="form-label">
                    Subject
                </label>

                <select class="form-select" id="f_subject" name="subject_id">
                    <option value="0">All subjects</option>

                    <?php foreach ($subjects as $s): ?>
                        <option value="<?= (int)$s['id'] ?>"
                            <?= $filters['subject_id'] === (int)$s['id'] ? 'selected' : '' ?>>
                            <?= e($s['subject_name']) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="col-lg-2 col-md-6">
                <label for="f_priority" class="form-label">
                    Priority
                </label>

                <select class="form-select" id="f_priority" name="priority">
                    <option value="">All priorities</option>

                    <?php foreach ($priorities as $p): ?>
                        <option value="<?= e($p) ?>"
                            <?= $filters['priority'] === $p ? 'selected' : '' ?>>
                            <?= e(ucfirst($p)) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="col-lg-2 col-md-6">
                <label for="f_status" class="form-label">
                    Status
                </label>

                <select class="form-select" id="f_status" name="status">
                    <option value="">All statuses</option>

                    <?php foreach ($statuses as $st): ?>
                        <option value="<?= e($st) ?>"
                            <?= $filters['status'] === $st ? 'selected' : '' ?>>
                            <?= e(ucwords(str_replace('_', ' ', $st))) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="col-lg-2 col-md-12 d-flex gap-2">
                <button type="submit" class="assignment-filter-btn">
                    <i class="bi bi-search"></i>
                    Filter
                </button>

                <a href="<?= BASE_URL ?>/assignments.php"
                   class="assignment-reset-btn"
                   title="Reset filters">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>

        </form>
    </section>


    <!-- Main Assignment Layout -->
    <div class="row g-4">

        <!-- Add / Edit Assignment -->
        <div class="col-lg-4">

            <section class="assignment-form-card">

                <div class="assignment-card-heading">

                    <div class="assignment-heading-icon">
                        <i class="bi bi-<?= $editId ? 'pencil-square' : 'plus-lg' ?>"></i>
                    </div>

                    <div>
                        <h5>
                            <?= $editId ? 'Edit Assignment' : 'Create New Task' ?>
                        </h5>

                        <p>
                            <?= $editId
                                ? 'Update your assignment details.'
                                : 'Add something you need to accomplish.' ?>
                        </p>
                    </div>

                </div>


                <?php if (!empty($errors)): ?>

                    <div class="alert alert-danger assignment-error-alert">
                        <div class="d-flex gap-2">
                            <i class="bi bi-exclamation-triangle-fill"></i>

                            <ul class="mb-0">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= e($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>

                <?php endif; ?>


                <?php if (empty($subjects)): ?>

                    <div class="assignment-empty-subject">
                        <i class="bi bi-journal-plus"></i>

                        <h6>No subjects yet</h6>

                        <p>Create a subject before adding an assignment.</p>

                        <a href="<?= BASE_URL ?>/subjects.php">
                            Add a subject
                            <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>

                <?php else: ?>

                    <form id="assignmentForm"
                          method="POST"
                          action="<?= BASE_URL ?>/assignments.php"
                          novalidate>

                        <?= csrf_field() ?>

                        <input type="hidden"
                               name="action"
                               value="<?= $editId ? 'update' : 'create' ?>">

                        <?php if ($editId): ?>
                            <input type="hidden"
                                   name="id"
                                   value="<?= (int)$editId ?>">
                        <?php endif; ?>


                        <div class="mb-3">
                            <label for="title" class="form-label">
                                Assignment title
                            </label>

                            <input type="text"
                                   class="form-control"
                                   id="title"
                                   name="title"
                                   value="<?= e($form['title']) ?>"
                                   maxlength="200"
                                   placeholder="What do you need to do?"
                                   required>

                            <div class="invalid-feedback">
                                Title cannot be empty.
                            </div>
                        </div>


                        <div class="mb-3">
                            <label for="subject_id" class="form-label">
                                Subject
                            </label>

                            <select class="form-select"
                                    id="subject_id"
                                    name="subject_id"
                                    required>

                                <option value="">Choose a subject</option>

                                <?php foreach ($subjects as $s): ?>
                                    <option value="<?= (int)$s['id'] ?>"
                                        <?= (int)$form['subject_id'] === (int)$s['id'] ? 'selected' : '' ?>>
                                        <?= e($s['subject_name']) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>

                            <div class="invalid-feedback">
                                Please choose a subject.
                            </div>
                        </div>


                        <div class="row">

                            <div class="col-6 mb-3">
                                <label for="priority" class="form-label">
                                    Priority
                                </label>

                                <select class="form-select"
                                        id="priority"
                                        name="priority">

                                    <?php foreach ($priorities as $p): ?>
                                        <option value="<?= e($p) ?>"
                                            <?= $form['priority'] === $p ? 'selected' : '' ?>>
                                            <?= e(ucfirst($p)) ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>


                            <div class="col-6 mb-3">
                                <label for="status" class="form-label">
                                    Status
                                </label>

                                <select class="form-select"
                                        id="status"
                                        name="status">

                                    <?php foreach ($statuses as $st): ?>
                                        <option value="<?= e($st) ?>"
                                            <?= $form['status'] === $st ? 'selected' : '' ?>>
                                            <?= e(ucwords(str_replace('_', ' ', $st))) ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>

                        </div>


                        <div class="mb-3">
                            <label for="due_date" class="form-label">
                                Due date
                            </label>

                            <input type="date"
                                   class="form-control"
                                   id="due_date"
                                   name="due_date"
                                   value="<?= e($form['due_date']) ?>"
                                   required>

                            <div class="invalid-feedback">
                                Please choose a due date.
                            </div>
                        </div>


                        <div class="mb-4">
                            <label for="description" class="form-label">
                                Description
                                <span class="assignment-optional">(optional)</span>
                            </label>

                            <textarea class="form-control"
                                      id="description"
                                      name="description"
                                      rows="3"
                                      maxlength="2000"
                                      placeholder="Add some notes about this task..."><?= e($form['description']) ?></textarea>
                        </div>


                        <div class="assignment-form-actions">

                            <button type="submit" class="assignment-submit-btn">
                                <i class="bi bi-<?= $editId ? 'check2-circle' : 'plus-circle' ?>"></i>

                                <?= $editId ? 'Save Changes' : 'Add Assignment' ?>
                            </button>

                            <?php if ($editId): ?>
                                <a href="<?= BASE_URL ?>/assignments.php"
                                   class="assignment-cancel-btn">
                                    Cancel
                                </a>
                            <?php endif; ?>

                        </div>

                    </form>

                <?php endif; ?>

            </section>

        </div>


        <!-- Assignment List -->
        <div class="col-lg-8">

            <section class="assignment-list-card">

                <div class="assignment-list-heading">

                    <div class="assignment-card-heading">

                        <div class="assignment-heading-icon">
                            <i class="bi bi-list-task"></i>
                        </div>

                        <div>
                            <h5>Your task list</h5>
                            <p>Keep track of everything you need to finish.</p>
                        </div>

                    </div>

                    <span class="assignment-count">
                        <?= (int)$total ?> total
                    </span>

                </div>


                <?php if (empty($assignments)): ?>

                    <div class="assignment-empty-state">

                        <div class="assignment-empty-icon">
                            <i class="bi bi-clipboard2-check"></i>
                        </div>

                        <h5>No assignments found</h5>

                        <p>
                            Nothing to show here right now.
                            Try changing your filters or create a new assignment.
                        </p>

                        <a href="<?= BASE_URL ?>/assignments.php">
                            <i class="bi bi-arrow-counterclockwise"></i>
                            View all assignments
                        </a>

                    </div>

                <?php else: ?>

                    <div class="table-responsive assignment-table-wrap">

                        <table class="table align-middle assignment-table"
                               id="assignmentsTable"
                               data-today="<?= e($today) ?>">

                            <thead>
                                <tr>
                                    <th>Assignment</th>
                                    <th>Subject</th>
                                    <th>Priority</th>
                                    <th>Due date</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($assignments as $a): ?>

                                    <?php
                                    $overdue = $a['status'] !== 'completed'
                                        && $a['due_date'] < $today;
                                    ?>

                                    <tr data-id="<?= (int)$a['id'] ?>"
                                        data-due="<?= e($a['due_date']) ?>">

                                        <td>
                                            <div class="assignment-task-title">
                                                <span class="assignment-task-icon">
                                                    <i class="bi bi-file-earmark-text"></i>
                                                </span>

                                                <span>
                                                    <?= e($a['title']) ?>
                                                </span>
                                            </div>
                                        </td>


                                        <td>
                                            <span class="assignment-subject-name">
                                                <?= e($a['subject_name']) ?>
                                            </span>
                                        </td>


                                        <td>
                                            <span class="badge bg-<?= $priorityBadge[$a['priority']] ?>">
                                                <?= e(ucfirst($a['priority'])) ?>
                                            </span>
                                        </td>


                                        <td class="text-nowrap">
                                            <span class="assignment-due-date">
                                                <i class="bi bi-calendar3"></i>
                                                <?= e(date('d M Y', strtotime($a['due_date']))) ?>
                                            </span>

                                            <span class="badge bg-danger overdue-badge <?= $overdue ? '' : 'd-none' ?>">
                                                Overdue
                                            </span>
                                        </td>


                                        <td>
                                            <div class="d-flex align-items-center gap-2">

                                                <select class="form-select form-select-sm js-status-select"
                                                        style="min-width: 130px;"
                                                        data-id="<?= (int)$a['id'] ?>"
                                                        data-original="<?= e($a['status']) ?>"
                                                        aria-label="Change status">

                                                    <?php foreach ($statuses as $st): ?>
                                                        <option value="<?= e($st) ?>"
                                                            <?= $a['status'] === $st ? 'selected' : '' ?>>
                                                            <?= e(ucwords(str_replace('_', ' ', $st))) ?>
                                                        </option>
                                                    <?php endforeach; ?>

                                                </select>

                                                <span class="spinner-border spinner-border-sm text-primary d-none js-row-spinner"
                                                      role="status"></span>

                                            </div>
                                        </td>


                                        <td class="text-end text-nowrap">

                                            <div class="assignment-action-buttons">

                                                <a href="<?= BASE_URL ?>/assignments.php?edit=<?= (int)$a['id'] ?>"
                                                   class="btn btn-sm btn-outline-primary"
                                                   title="Edit assignment">
                                                    <i class="bi bi-pencil-square"></i>
                                                </a>

                                                <form method="POST"
                                                      action="<?= BASE_URL ?>/assignments.php"
                                                      class="d-inline delete-assignment-form">

                                                    <?= csrf_field() ?>

                                                    <input type="hidden"
                                                           name="action"
                                                           value="delete">

                                                    <input type="hidden"
                                                           name="id"
                                                           value="<?= (int)$a['id'] ?>">

                                                    <button type="submit"
                                                            class="btn btn-sm btn-outline-danger"
                                                            title="Delete assignment">
                                                        <i class="bi bi-trash3"></i>
                                                    </button>

                                                </form>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>


                    <!-- Pagination -->
                    <div class="assignment-pagination">

                        <small class="assignment-showing-text">
                            Showing
                            <?= $offset + 1 ?>–<?= $offset + count($assignments) ?>
                            of <?= $total ?> assignments
                        </small>


                        <?php if ($totalPages > 1): ?>

                            <nav aria-label="Assignment pagination">

                                <ul class="pagination pagination-sm mb-0">

                                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                        <a class="page-link"
                                           href="<?= e($pageUrl($page - 1)) ?>"
                                           aria-label="Previous page">
                                            <i class="bi bi-chevron-left"></i>
                                        </a>
                                    </li>


                                    <?php for (
                                        $p = max(1, $page - 2);
                                        $p <= min($totalPages, $page + 2);
                                        $p++
                                    ): ?>

                                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                            <a class="page-link"
                                               href="<?= e($pageUrl($p)) ?>">
                                                <?= $p ?>
                                            </a>
                                        </li>

                                    <?php endfor; ?>


                                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                        <a class="page-link"
                                           href="<?= e($pageUrl($page + 1)) ?>"
                                           aria-label="Next page">
                                            <i class="bi bi-chevron-right"></i>
                                        </a>
                                    </li>

                                </ul>

                            </nav>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </section>

        </div>

    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
