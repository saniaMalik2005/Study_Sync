
<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/Subject.php';

require_login();

$subjectModel = new Subject();
$userId = (int)$_SESSION['user_id'];

$errors = [];
$editId = null;
$formName = '';
$formDescription = '';

// Edit mode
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

// Form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Invalid form submission. Please try again.');
        redirect('subjects.php');
    }

    $action = $_POST['action'] ?? '';

    // Delete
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

            if ($ex->getCode() === '23000') {
                set_flash('warning', 'This subject is still in use, so it cannot be deleted.');
            } else {
                set_flash('danger', 'Something went wrong, try again.');
            }
        }

        redirect('subjects.php');
    }

    // Create / Update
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

// Load subjects
try {
    $subjects = $subjectModel->getAllByUser($userId);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $subjects = [];
    $errors[] = 'Could not load subjects. Please try again.';
}

$pageTitle = 'Subjects';
$pageCss = 'subjects.css';

require_once __DIR__ . '/includes/header.php';
?>

<div class="subjects-page">

    <!-- Hero -->
    <section class="subjects-hero">
        <div class="subjects-hero-content">
            <div class="subjects-eyebrow">
                <i class="bi bi-stars"></i>
                YOUR PERSONAL LEARNING SPACE
            </div>

            <h1>Subject Library</h1>

            <p>
                Organize your learning journey. Keep all your subjects
                in one beautiful, organized place.
            </p>

            <div class="subjects-hero-meta">
                <span><i class="bi bi-book-half"></i>
                    <?= count($subjects) ?> <?= count($subjects) === 1 ? 'Subject' : 'Subjects' ?> in your library
                </span>
                <span><i class="bi bi-check-circle"></i> Keep learning, keep growing</span>
            </div>
        </div>

        <div class="subjects-hero-decoration">
            <i class="bi bi-journal-bookmark-fill"></i>
        </div>
    </section>

    <!-- Main content -->
    <div class="row g-4">

        <!-- Form -->
        <div class="col-lg-4">
            <div class="subjects-form-card">

                <div class="subjects-card-heading">
                    <div class="subjects-heading-icon">
                        <i class="bi bi-<?= $editId ? 'pencil-square' : 'plus-lg' ?>"></i>
                    </div>

                    <div>
                        <h2><?= $editId ? 'Edit Subject' : 'Add New Subject' ?></h2>
                        <p><?= $editId ? 'Update your subject details.' : 'Create a new learning space.' ?></p>
                    </div>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger subjects-error-alert">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form id="subjectForm" method="POST"
                      action="<?= BASE_URL ?>/subjects.php" novalidate>

                    <?= csrf_field() ?>

                    <input type="hidden" name="action"
                           value="<?= $editId ? 'update' : 'create' ?>">

                    <?php if ($editId): ?>
                        <input type="hidden" name="id" value="<?= (int)$editId ?>">
                    <?php endif; ?>

                    <div class="mb-4">
                        <label for="subject_name" class="form-label">
                            Subject Name <span class="subjects-required">*</span>
                        </label>

                        <div class="subjects-field-icon">
                            <i class="bi bi-book"></i>
                            <input type="text" class="form-control"
                                   id="subject_name" name="subject_name"
                                   value="<?= e($formName) ?>"
                                   maxlength="100" required
                                   placeholder="e.g. Mathematics">
                        </div>

                        <div class="invalid-feedback">
                            Subject name cannot be empty.
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="description" class="form-label">
                            Description <span class="subjects-optional">OPTIONAL</span>
                        </label>

                        <textarea class="form-control"
                                  id="description" name="description"
                                  rows="5" maxlength="1000"
                                  placeholder="What will you learn in this subject?"><?= e($formDescription) ?></textarea>

                        <div class="subjects-helper-text">
                            A short note to help you remember this subject.
                        </div>
                    </div>

                    <div class="subjects-form-actions">
                        <button type="submit" class="subjects-submit-btn">
                            <i class="bi bi-<?= $editId ? 'check2-circle' : 'plus-circle' ?>"></i>
                            <?= $editId ? 'Save Changes' : 'Create Subject' ?>
                        </button>

                        <?php if ($editId): ?>
                            <a href="<?= BASE_URL ?>/subjects.php" class="subjects-cancel-btn">
                                Cancel
                            </a>
                        <?php endif; ?>
                    </div>
                </form>

                <div class="subjects-form-tip">
                    <i class="bi bi-lightbulb"></i>
                    <span>Tip: Use clear subject names to keep your study plan organized.</span>
                </div>
            </div>
        </div>

        <!-- Subject library -->
        <div class="col-lg-8">
            <div class="subjects-library-card">

                <div class="subjects-library-heading">
                    <div>
                        <div class="subjects-library-title">
                            <div class="subjects-heading-icon">
                                <i class="bi bi-collection"></i>
                            </div>
                            <div>
                                <h2>My Learning Collection</h2>
                                <p>All your subjects, gathered in one place.</p>
                            </div>
                        </div>
                    </div>

                    <span class="subjects-count">
                        <?= count($subjects) ?> TOTAL
                    </span>
                </div>

                <?php if (empty($subjects)): ?>

                    <div class="subjects-empty-state">
                        <div class="subjects-empty-icon">
                            <i class="bi bi-journal-plus"></i>
                        </div>

                        <h3>Your library is waiting!</h3>

                        <p>
                            You haven't added any subjects yet.
                            Create your first subject using the form.
                        </p>
                    </div>

                <?php else: ?>

                    <div class="subjects-grid">
                        <?php
                        $subjectColors = [
                            'violet', 'cyan', 'pink', 'amber',
                            'blue', 'green', 'rose', 'indigo'
                        ];
                        ?>

                        <?php foreach ($subjects as $index => $subject): ?>
                            <?php
                            $color = $subjectColors[$index % count($subjectColors)];
                            $subjectName = (string)$subject['subject_name'];
                            $initial = mb_strtoupper(mb_substr($subjectName, 0, 1));
                            ?>

                            <article class="subject-item-card">
                                <div class="subject-item-top">
                                    <div class="subject-avatar <?= e($color) ?>">
                                        <?= e($initial) ?>
                                    </div>

                                    <span class="subject-number">
                                        <?= str_pad((string)($index + 1), 2, '0', STR_PAD_LEFT) ?>
                                    </span>
                                </div>

                                <h3><?= e($subjectName) ?></h3>

                                <p class="subject-description">
                                    <?php if (!empty($subject['description'])): ?>
                                        <?= e($subject['description']) ?>
                                    <?php else: ?>
                                        <span>No description added yet.</span>
                                    <?php endif; ?>
                                </p>

                                <div class="subject-item-footer">
                                    <span class="subject-label">
                                        <i class="bi bi-bookmark-check"></i>
                                        Learning subject
                                    </span>

                                    <div class="subject-actions">
                                        <a href="<?= BASE_URL ?>/subjects.php?edit=<?= (int)$subject['id'] ?>"
                                           class="subject-edit-btn"
                                           title="Edit subject"
                                           aria-label="Edit <?= e($subjectName) ?>">
                                            <i class="bi bi-pencil"></i>
                                        </a>

                                        <form method="POST"
                                              action="<?= BASE_URL ?>/subjects.php"
                                              class="d-inline delete-form">
                                            <?= csrf_field() ?>

                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id"
                                                   value="<?= (int)$subject['id'] ?>">

                                            <button type="submit"
                                                    class="subject-delete-btn"
                                                    title="Delete subject"
                                                    aria-label="Delete <?= e($subjectName) ?>">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                <?php endif; ?>

            </div>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
