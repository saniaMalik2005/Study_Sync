<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/User.php';

// Admin chhara keu dhukte parbe na (role database theke check hoy)
require_admin();

$userModel = new User();
$myId      = (int)$_SESSION['user_id'];
$roles     = ['student', 'admin'];

$perPage = 10;
$page    = max(1, (int)($_GET['page'] ?? 1));

// ---------- Form submit (role bodlano / user mucha) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $page = max(1, (int)($_POST['page'] ?? 1));
    $back = 'admin.php?page=' . $page;

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid form submission. Please try again.');
        redirect($back);
    }

    $action   = $_POST['action'] ?? '';
    $targetId = (int)($_POST['id'] ?? 0);

    // Nijeke bodlano ba mucha jabe na
    if ($targetId === $myId) {
        set_flash('warning', 'You cannot change or delete your own account here.');
        redirect($back);
    }

    try {
        $target = $userModel->findById($targetId);

        if (!$target) {
            set_flash('warning', 'User not found.');
            redirect($back);
        }

        if ($action === 'change_role') {
            $newRole = $_POST['role'] ?? '';

            if (!in_array($newRole, $roles, true)) {
                set_flash('danger', 'Invalid role.');
            } else {
                $userModel->updateRole($targetId, $newRole);
                set_flash('success', 'Role updated for ' . $target['name'] . '.');
            }
        } elseif ($action === 'delete_user') {
            // Admin ke sorasori mucha jabe na, age student kore nite hobe
            if ($target['role'] === 'admin') {
                set_flash('warning', 'Admins cannot be deleted. Change the role to student first.');
            } else {
                $userModel->deleteWithData($targetId);
                set_flash('success', 'User ' . $target['name'] . ' and all their data were deleted.');
            }
        }
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        set_flash('danger', 'Something went wrong, try again.');
    }

    redirect($back);
}

// ---------- Data ane ----------
$stats      = ['users' => 0, 'admins' => 0, 'new_users' => 0, 'subjects' => 0,
               'assignments' => 0, 'completed' => 0, 'sessions' => 0];
$users      = [];
$total      = 0;
$totalPages = 1;
$offset     = 0;
$loadError  = false;

try {
    $stats      = $userModel->adminStats(date('Y-m-d 00:00:00', strtotime('-7 days')));
    $total      = $userModel->countAll();
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page       = min($page, $totalPages);
    $offset     = ($page - 1) * $perPage;
    $users      = $userModel->getPage($perPage, $offset);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $loadError = true;
}

$statCards = [
    ['Users',              $stats['users'],       'bi-people',        'info'],
    ['New (last 7 days)',  $stats['new_users'],   'bi-person-plus',   'success'],
    ['Assignments',        $stats['assignments'], 'bi-list-check',    'pending'],
    ['Study sessions',     $stats['sessions'],    'bi-calendar-event', 'danger'],
];

$pageTitle = 'Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h2 class="mb-0">Admin Dashboard</h2>
        <p class="text-muted mb-0">Manage users and see how the app is used.</p>
    </div>
    <span class="badge bg-primary"><i class="bi bi-shield-lock me-1"></i>Admin only</span>
</div>

<?php if ($loadError): ?>
    <div class="alert alert-warning">Could not load some data. Please try again.</div>
<?php endif; ?>

<!-- Stats -->
<div class="row g-3 mb-4">
    <?php foreach ($statCards as [$label, $value, $icon, $tone]): ?>
        <div class="col-6 col-lg-3">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon <?= e($tone) ?>"><i class="bi <?= e($icon) ?>"></i></div>
                    <div>
                        <div class="text-muted small"><?= e($label) ?></div>
                        <div class="stat-number"><?= (int)$value ?></div>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card mb-4">
    <div class="card-body">
        <?php
        $done    = (int)$stats['completed'];
        $all     = (int)$stats['assignments'];
        $percent = $all > 0 ? (int)round($done / $all * 100) : 0;
        ?>
        <div class="d-flex flex-wrap justify-content-between mb-2 gap-1">
            <span class="fw-semibold">Completion across all users</span>
            <span class="text-muted small">
                <?= $done ?> of <?= $all ?> assignments completed
                &middot; <?= (int)$stats['subjects'] ?> subjects
                &middot; <?= (int)$stats['admins'] ?> admin(s)
            </span>
        </div>
        <div class="progress" role="progressbar" aria-label="Completion"
             aria-valuenow="<?= $percent ?>" aria-valuemin="0" aria-valuemax="100" style="height: 22px;">
            <div class="progress-bar bg-success" style="width: <?= $percent ?>%;"><?= $percent ?>%</div>
        </div>
    </div>
</div>

<!-- Users -->
<div class="card">
    <div class="card-body p-4">
        <h5 class="card-title mb-3">Users (<?= (int)$total ?>)</h5>

        <?php if (empty($users)): ?>
            <p class="text-muted mb-0">No users found.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Assignments</th>
                            <th>Joined</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <?php $isMe = (int)$u['id'] === $myId; ?>
                            <tr>
                                <td class="fw-semibold text-nowrap">
                                    <?= e($u['name']) ?>
                                    <?php if ($isMe): ?>
                                        <span class="badge bg-secondary">You</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($u['email']) ?></td>
                                <td>
                                    <span class="badge bg-<?= $u['role'] === 'admin' ? 'primary' : 'secondary' ?>">
                                        <?= e(ucfirst($u['role'])) ?>
                                    </span>
                                </td>
                                <td><?= (int)$u['assignment_count'] ?></td>
                                <td class="text-nowrap"><?= e(date('d M Y', strtotime($u['created_at']))) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ($isMe): ?>
                                        <span class="text-muted small">-</span>
                                    <?php else: ?>
                                        <!-- Role bodlano -->
                                        <form method="POST" action="<?= BASE_URL ?>/admin.php" class="d-inline-flex gap-1">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="change_role">
                                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                            <input type="hidden" name="page" value="<?= (int)$page ?>">
                                            <select name="role" class="form-select form-select-sm" style="width: 110px;"
                                                    aria-label="Role for <?= e($u['name']) ?>">
                                                <?php foreach ($roles as $r): ?>
                                                    <option value="<?= e($r) ?>" <?= $u['role'] === $r ? 'selected' : '' ?>>
                                                        <?= e(ucfirst($r)) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-outline-primary">Save</button>
                                        </form>

                                        <!-- Mucha: shudhu student ke -->
                                        <?php if ($u['role'] !== 'admin'): ?>
                                            <form method="POST" action="<?= BASE_URL ?>/admin.php" class="d-inline"
                                                  onsubmit="return confirm('Delete this user and ALL their subjects, assignments and sessions? This cannot be undone.');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_user">
                                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                                <input type="hidden" name="page" value="<?= (int)$page ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center mt-3">
                <small class="text-muted">
                    Showing <?= $offset + 1 ?>-<?= $offset + count($users) ?> of <?= (int)$total ?>
                </small>

                <?php if ($totalPages > 1): ?>
                    <nav>
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= BASE_URL ?>/admin.php?page=<?= $page - 1 ?>">Prev</a>
                            </li>
                            <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                                <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= BASE_URL ?>/admin.php?page=<?= $p ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= BASE_URL ?>/admin.php?page=<?= $page + 1 ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>