
<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/User.php';

// Admin-only access
require_admin();

$userModel = new User();
$myId      = (int) $_SESSION['user_id'];
$roles     = ['student', 'admin'];

$perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));

// Handle admin actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $page = max(1, (int) ($_POST['page'] ?? 1));
    $back = 'admin.php?page=' . $page;

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid form submission. Please try again.');
        redirect($back);
    }

    $action = $_POST['action'] ?? '';
    $targetId = (int) ($_POST['id'] ?? 0);

    if ($targetId <= 0 || $targetId === $myId) {
        set_flash('warning', 'Invalid user selection.');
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
                set_flash('danger', 'Invalid role selected.');
            } else {
                $userModel->updateRole($targetId, $newRole);
                set_flash('success', 'Role updated for ' . $target['name'] . '.');
            }
        } elseif ($action === 'delete_user') {
            if (($target['role'] ?? '') === 'admin') {
                set_flash('warning', 'Admins cannot be deleted. Change the role to student first.');
            } else {
                $userModel->deleteWithData($targetId);
                set_flash('success', 'User ' . $target['name'] . ' and their data were deleted.');
            }
        } else {
            set_flash('danger', 'Unknown action.');
        }
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        set_flash('danger', 'Something went wrong. Please try again.');
    }

    redirect($back);
}

// Load dashboard data
$stats = [
    'users' => 0,
    'admins' => 0,
    'new_users' => 0,
    'subjects' => 0,
    'assignments' => 0,
    'completed' => 0,
    'sessions' => 0
];

$users = [];
$total = 0;
$totalPages = 1;
$offset = 0;
$loadError = false;

try {
    $stats = $userModel->adminStats(
        date('Y-m-d 00:00:00', strtotime('-7 days'))
    );

    $total = $userModel->countAll();
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $users = $userModel->getPage($perPage, $offset);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $loadError = true;
}

$done = (int) ($stats['completed'] ?? 0);
$all = (int) ($stats['assignments'] ?? 0);
$percent = $all > 0 ? (int) round(($done / $all) * 100) : 0;

$statCards = [
    [
        'label' => 'Total users',
        'value' => (int) ($stats['users'] ?? 0),
        'icon' => 'bi-people',
        'tone' => 'violet',
        'note' => 'Registered accounts'
    ],
    [
        'label' => 'New users',
        'value' => (int) ($stats['new_users'] ?? 0),
        'icon' => 'bi-person-plus',
        'tone' => 'cyan',
        'note' => 'In the last 7 days'
    ],
    [
        'label' => 'Assignments',
        'value' => $all,
        'icon' => 'bi-list-check',
        'tone' => 'pink',
        'note' => 'Across all accounts'
    ],
    [
        'label' => 'Study sessions',
        'value' => (int) ($stats['sessions'] ?? 0),
        'icon' => 'bi-stopwatch',
        'tone' => 'blue',
        'note' => 'Total recorded sessions'
    ],
];

$pageTitle = 'Admin Dashboard';
$pageCss = 'admin.css';

require_once __DIR__ . '/includes/header.php';
?>

<div class="admin-page">

    <!-- Hero -->
    <section class="admin-hero mb-4">
        <div class="admin-hero-content">
            <div class="admin-eyebrow">
                <i class="bi bi-shield-check"></i>
                CONTROL CENTER
            </div>

            <h1>Admin Dashboard</h1>

            <p>
                Manage your StudySync community, monitor activity
                and keep everything organized.
            </p>

            <div class="admin-hero-meta">
                <span><i class="bi bi-shield-lock"></i> Administrator access</span>
                <span><i class="bi bi-calendar3"></i> <?= e(date('d M Y')) ?></span>
            </div>
        </div>

        <div class="admin-hero-art" aria-hidden="true">
            <div class="admin-orbit admin-orbit-one"></div>
            <div class="admin-orbit admin-orbit-two"></div>
            <div class="admin-shield">
                <i class="bi bi-shield-lock-fill"></i>
            </div>
            <span class="admin-art-dot dot-one"></span>
            <span class="admin-art-dot dot-two"></span>
            <span class="admin-art-dot dot-three"></span>
        </div>
    </section>

    <?php if ($loadError): ?>
        <div class="alert alert-warning shadow-sm">
            <i class="bi bi-exclamation-triangle me-2"></i>
            Could not load some dashboard data. Please refresh the page.
        </div>
    <?php endif; ?>

    <!-- Statistics -->
    <section class="mb-4">
        <div class="admin-section-heading">
            <div>
                <span class="admin-section-kicker">OVERVIEW</span>
                <h2>Platform statistics</h2>
            </div>
            <span class="admin-live-label">
                <span></span> Live database totals
            </span>
        </div>

        <div class="admin-stat-grid">
            <?php foreach ($statCards as $card): ?>
                <article class="admin-stat-card">
                    <div class="admin-stat-top">
                        <div class="admin-stat-icon <?= e($card['tone']) ?>">
                            <i class="bi <?= e($card['icon']) ?>"></i>
                        </div>
                        <span class="admin-stat-decoration">
                            <i class="bi bi-arrow-up-right"></i>
                        </span>
                    </div>

                    <div class="admin-stat-value">
                        <?= number_format($card['value']) ?>
                    </div>

                    <div class="admin-stat-label">
                        <?= e($card['label']) ?>
                    </div>

                    <div class="admin-stat-note">
                        <?= e($card['note']) ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Completion overview -->
    <section class="admin-completion-card mb-4">
        <div class="admin-completion-header">
            <div>
                <span class="admin-section-kicker">LEARNING ACTIVITY</span>
                <h2>Assignment completion</h2>
                <p>Overall progress across all registered users.</p>
            </div>

            <div class="admin-completion-number">
                <?= $percent ?><small>%</small>
            </div>
        </div>

        <div class="admin-progress-track"
             role="progressbar"
             aria-label="Assignment completion"
             aria-valuenow="<?= $percent ?>"
             aria-valuemin="0"
             aria-valuemax="100">
            <div class="admin-progress-fill" style="width: <?= $percent ?>%"></div>
        </div>

        <div class="admin-completion-footer">
            <span>
                <i class="bi bi-check-circle-fill"></i>
                <?= number_format($done) ?> completed
            </span>
            <span><?= number_format(max(0, $all - $done)) ?> remaining</span>
            <span>
                <i class="bi bi-book"></i>
                <?= number_format((int) ($stats['subjects'] ?? 0)) ?> subjects
            </span>
            <span>
                <i class="bi bi-shield-check"></i>
                <?= number_format((int) ($stats['admins'] ?? 0)) ?> admins
            </span>
        </div>
    </section>

    <!-- User management -->
    <section class="admin-users-section">
        <div class="admin-section-heading admin-users-heading">
            <div>
                <span class="admin-section-kicker">COMMUNITY</span>
                <h2>User management</h2>
                <p>Manage accounts, access roles and user activity.</p>
            </div>

            <div class="admin-user-count">
                <i class="bi bi-people-fill"></i>
                <?= number_format($total) ?> users
            </div>
        </div>

        <div class="admin-table-card">

            <?php if (empty($users)): ?>
                <div class="admin-empty-state">
                    <div><i class="bi bi-people"></i></div>
                    <h3>No users found</h3>
                    <p>There are no registered users to display.</p>
                </div>
            <?php else: ?>

                <div class="table-responsive">
                    <table class="table admin-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Email address</th>
                                <th>Role</th>
                                <th>Assignments</th>
                                <th>Joined</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($users as $u): ?>
                                <?php
                                $isMe = (int) $u['id'] === $myId;
                                $isAdmin = ($u['role'] ?? '') === 'admin';
                                $userInitial = mb_strtoupper(
                                    mb_substr($u['name'] ?? '?', 0, 1)
                                );
                                ?>

                                <tr>
                                    <td>
                                        <div class="admin-user-cell">
                                            <div class="admin-user-avatar <?= $isAdmin ? 'is-admin' : '' ?>">
                                                <?= e($userInitial) ?>
                                            </div>

                                            <div class="admin-user-info">
                                                <strong><?= e($u['name']) ?></strong>
                                                <?php if ($isMe): ?>
                                                    <span class="admin-you-label">YOU</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>

                                    <td class="admin-email-cell">
                                        <?= e($u['email']) ?>
                                    </td>

                                    <td>
                                        <span class="admin-role-badge <?= $isAdmin ? 'role-admin' : 'role-student' ?>">
                                            <i class="bi <?= $isAdmin ? 'bi-shield-fill-check' : 'bi-person' ?>"></i>
                                            <?= e(ucfirst($u['role'])) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="admin-assignment-count">
                                            <i class="bi bi-journal-check"></i>
                                            <?= (int) $u['assignment_count'] ?>
                                        </span>
                                    </td>

                                    <td class="admin-date-cell">
                                        <?= !empty($u['created_at'])
                                            ? e(date('d M Y', strtotime($u['created_at'])))
                                            : '—' ?>
                                    </td>

                                    <td class="text-end">
                                        <?php if ($isMe): ?>
                                            <span class="admin-current-user">
                                                <i class="bi bi-check-circle-fill"></i>
                                                Current account
                                            </span>
                                        <?php else: ?>
                                            <div class="admin-action-group">

                                                <form method="POST"
                                                      action="<?= BASE_URL ?>/admin.php"
                                                      class="admin-role-form">
                                                    <?= csrf_field() ?>

                                                    <input type="hidden" name="action" value="change_role">
                                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                                    <input type="hidden" name="page" value="<?= (int) $page ?>">

                                                    <select name="role"
                                                            class="form-select admin-role-select"
                                                            aria-label="Role for <?= e($u['name']) ?>">
                                                        <?php foreach ($roles as $r): ?>
                                                            <option value="<?= e($r) ?>"
                                                                <?= ($u['role'] ?? '') === $r ? 'selected' : '' ?>>
                                                                <?= e(ucfirst($r)) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>

                                                    <button type="submit"
                                                            class="admin-save-btn"
                                                            title="Save role">
                                                        <i class="bi bi-check2"></i>
                                                    </button>
                                                </form>

                                                <?php if (!$isAdmin): ?>
                                                    <form method="POST"
                                                          action="<?= BASE_URL ?>/admin.php"
                                                          onsubmit="return confirm('Delete this user and their data? This action cannot be undone.');">
                                                        <?= csrf_field() ?>

                                                        <input type="hidden" name="action" value="delete_user">
                                                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                                        <input type="hidden" name="page" value="<?= (int) $page ?>">

                                                        <button type="submit"
                                                                class="admin-delete-btn"
                                                                title="Delete user"
                                                                aria-label="Delete <?= e($u['name']) ?>">
                                                            <i class="bi bi-trash3"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="admin-table-footer">
                    <span class="admin-showing-text">
                        Showing
                        <strong><?= $offset + 1 ?>–<?= $offset + count($users) ?></strong>
                        of <strong><?= number_format($total) ?></strong> users
                    </span>

                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="User pages">
                            <ul class="pagination admin-pagination mb-0">
                                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link"
                                       href="<?= BASE_URL ?>/admin.php?page=<?= max(1, $page - 1) ?>"
                                       aria-label="Previous page">
                                        <i class="bi bi-chevron-left"></i>
                                    </a>
                                </li>

                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                ?>

                                <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                                    <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                        <a class="page-link"
                                           href="<?= BASE_URL ?>/admin.php?page=<?= $p ?>">
                                            <?= $p ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>

                                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                    <a class="page-link"
                                       href="<?= BASE_URL ?>/admin.php?page=<?= min($totalPages, $page + 1) ?>"
                                       aria-label="Next page">
                                        <i class="bi bi-chevron-right"></i>
                                    </a>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>

            <?php endif; ?>
        </div>
    </section>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
