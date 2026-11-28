<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/Subject.php';

require_login();

$subjectModel = new Subject();
$userId = (int)$_SESSION['user_id'];

$errors = [];
$editId = null;          // null mane "notun subject" mode
$formName = '';
$formDescription = '';

// ---------- Edit mode: ?edit=5 ----------
if (isset($_GET['edit'])) {
    try {
        $editSubject = $subjectModel->findForUser((int)$_GET['edit'], $userId);
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $editSubject = null;
    }

    if ($editSubject) {
        $editId = (int)$editSubject['id'];
        $formName = $editSubject['subject_name'];
        $formDescription = $editSubject['description'] ?? '';
    } else {
        set_flash('warning', 'Subject not found.');
        redirect('subjects.php');
    }
}

// ---------- Form submit ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid form submission. Please try again.');
        redirect('subjects.php');
    }

    $action = $_POST['action'] ?? '';

    // ----- Delete -----
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);

        try {
            if ($subjectModel->hasLinkedRecords($id, $userId)) {
                set_flash('warning', 'This subject has assignments or study sessions, so it cannot be deleted.');
            } elseif ($subjectModel->delete($id, $userId)) {
                set_flash('success', 'Subject deleted.');
            } else {
                set_flash('warning', 'Subject not found.');
            }
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            // 23000 = foreign key rule ta database e atke diyeche
            if ($ex->getCode() === '23000') {
                set_flash('warning', 'This subject is still in use, so it cannot be deleted.');
            } else {
                set_flash('danger', 'Something went wrong, try again.');
            }
        }
        redirect('subjects.php');
    }

    // ----- Create / Update -----
    if ($action === 'create' || $action === 'update') {
        $formName = trim($_POST['subject_name'] ?? '');
        $formDescription = trim($_POST['description'] ?? '');
        $editId = $action === 'update' ? (int)($_POST['id'] ?? 0) : null;

        if ($formName === '') {
            $errors[] = 'Subject name cannot be empty.';
        } elseif (mb_strlen($formName) > 100) {
            $errors[] = 'Subject name must be 100 characters or less.';
        }

        if (mb_strlen($formDescription) > 1000) {
            $errors[] = 'Description must be 1000 characters or less.';
        }

        if (empty($errors)) {
            try {
                if ($action === 'create') {
                    $subjectModel->create($userId, $formName, $formDescription);
                    set_flash('success', 'Subject added.');
                } else {
                    if ($subjectModel->findForUser($editId, $userId)) {
                        $subjectModel->update($editId, $userId, $formName, $formDescription);
                        set_flash('success', 'Subject updated.');
                    } else {
                        set_flash('warning', 'Subject not found.');
                    }
                }
                redirect('subjects.php');
            } catch (PDOException $ex) {
                error_log($ex->getMessage());
                $errors[] = 'Something went wrong, try again.';
            }
        }
    }
}

// ---------- List ----------
try {
    $subjects = $subjectModel->getAllByUser($userId);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $subjects = [];
    $errors[] = 'Could not load subjects. Please try again.';
}

$pageTitle = 'Subjects';
require_once __DIR__ . '/includes/header.php';
?>

<h2 class="mb-4">My Subjects</h2>

<div class="row g-4">

    <!-- Form -->
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h5 class="card-title mb-3"><?= $editId ? 'Edit Subject' : 'Add Subject' ?></h5>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form id="subjectForm" method="POST" action="<?= BASE_URL ?>/subjects.php" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editId ? 'update' : 'create' ?>">
                    <?php if ($editId): ?>
                        <input type="hidden" name="id" value="<?= (int)$editId ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="subject_name" class="form-label">Subject Name</label>
                        <input type="text" class="form-control" id="subject_name" name="subject_name"
                               value="<?= e($formName) ?>" maxlength="100" required>
                        <div class="invalid-feedback">Subject name cannot be empty.</div>
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label">Description (optional)</label>
                        <textarea class="form-control" id="description" name="description"
                                  rows="3" maxlength="1000"><?= e($formDescription) ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <?= $editId ? 'Update' : 'Add Subject' ?>
                    </button>
                    <?php if ($editId): ?>
                        <a href="<?= BASE_URL ?>/subjects.php" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- List -->
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <?php if (empty($subjects)): ?>
                    <p class="text-muted mb-0">No subjects yet. Add your first subject using the form.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Description</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($subjects as $subject): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e($subject['subject_name']) ?></td>
                                        <td class="text-muted"><?= e($subject['description'] ?? '') ?></td>
                                        <td class="text-end text-nowrap">
                                            <a href="<?= BASE_URL ?>/subjects.php?edit=<?= (int)$subject['id'] ?>"
                                               class="btn btn-sm btn-outline-primary">Edit</a>

                                            <form method="POST" action="<?= BASE_URL ?>/subjects.php"
                                                  class="d-inline delete-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$subject['id'] ?>">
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